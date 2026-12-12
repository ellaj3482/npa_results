<?php

// Keep the reply clean JSON: hold back any warnings or stray output
ini_set('display_errors', '0');
ob_start();

function respond($status, $message, $error = "none", $extra = [])
{
    if (ob_get_length()) {
        ob_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(["status" => $status, "error" => $error, "message" => $message] + $extra);
    exit();
}

function fail($message, $error)
{
    respond("failed", $message, $error);
}

// Give every older result without a saved photo the student's OLD photo,
// so that changing the profile does not change past results
function keep_old_photo($conn, $std_id, $old_profile)
{
    $tables = mysqli_query($conn, "SHOW TABLES LIKE 'results\\_%'");
    if (!$tables) {
        return false;
    }

    while ($row = mysqli_fetch_row($tables)) {
        $table = $row[0];
        if (!preg_match('/^results_[0-9]{4}[0-9_\-]*$/', $table)) {
            continue;
        }
        $column = mysqli_query($conn, "SHOW COLUMNS FROM `$table` LIKE 'std_profile'");
        if (!$column || mysqli_num_rows($column) == 0) {
            continue;
        }
        $stmt = mysqli_prepare($conn, "UPDATE `$table` SET std_profile = ? WHERE std_id = ? AND (std_profile IS NULL OR std_profile = '')");
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, "si", $old_profile, $std_id);
        $done = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$done) {
            return false;
        }
    }
    return true;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    fail("Unauthorized request method!", "REQUEST_METHOD");
}

require $_SERVER["DOCUMENT_ROOT"] . '/page_init.php';

$staff_id  = $_SESSION["staff_id"] ?? "";
$staff_cat = $_SESSION["staff_cat"] ?? "";

if (!$staff_id || !$staff_cat) {
    fail("Please login to continue!", "user_login");
}

if (($_POST["button_name"] ?? "") !== "change_photo") {
    fail("Unrecognized button name!", "Button Name");
}

// ---- Inputs ----
$std_id  = (int) ($_POST["std_id"] ?? 0);
$class   = trim($_POST["std_class"] ?? "");
$term    = trim($_POST["term"] ?? "");
$session = trim($_POST["session"] ?? "");
$scope   = $_POST["scope"] ?? "";

// $session becomes part of a table name, so its format is checked strictly
if (!$std_id || !$class || !$term
    || !preg_match('/^[0-9]{4}[\/_\-][0-9]{2,4}$/', $session)
    || !in_array($scope, ["result_only", "result_and_profile"], true)) {
    fail("Something went wrong, please reload the page and try again.", "invalid_input");
}

// ---- The result must already exist ----
$table = form_table_name("results_", $session);
$result = check_exist_table($conn, $table)
    ? collect_user_data3($conn, $table, "std_id", "term", "class", $std_id, $term, $class, "iss")
    : [];
$student = collect_user_data($conn, "students", "std_id", $std_id, "i");

if (!$student) {
    fail("Student not found.", "not_found");
}
if (!$result) {
    fail("Please save this student's result first, then change the photo.", "no_result");
}

// ---- Permission ----
$is_authorized = isset($authorized) && is_array($authorized) && in_array($staff_cat, $authorized);
$cteach = collect_user_data($conn, "staffs", "class_handling", $class, "s");
$is_class_teacher = !empty($cteach["staff_id"]) && $cteach["staff_id"] == $staff_id;
$is_uploader = !empty($result["staff_id"]) && $result["staff_id"] == $staff_id;

if (!$is_authorized) {
    if (result_lock($term, $session)) {
        fail("Result lock is on, so photos on previous terms or sessions cannot be changed. If it is absolutely necessary, please see the ICT Director or the Principal.", "result_lock");
    }
    if (!$is_class_teacher && !$is_uploader) {
        fail("You can only change photos on results of your class or results you uploaded.", "Authorization");
    }
}

// ---- Check the file really is a photo ----
$photo = $_FILES["photo"] ?? null;

if (!$photo || $photo["error"] !== UPLOAD_ERR_OK || !is_uploaded_file($photo["tmp_name"])) {
    fail("The photo did not upload, please try again.", "upload_error");
}
if ($photo["size"] > 5 * 1024 * 1024) {
    fail("The photo is too large. The limit is 5MB.", "file_size");
}

$info = getimagesize($photo["tmp_name"]);
$types = [IMAGETYPE_JPEG => "jpg", IMAGETYPE_PNG => "png", IMAGETYPE_WEBP => "webp"];

if (!$info || !isset($types[$info[2]])) {
    fail("Only JPG, PNG or WEBP photos are allowed.", "file_type");
}
$photo["name"] = "photo." . $types[$info[2]]; // extension from the content, not the user

// ---- Upload (the filename is unique, old photos are never overwritten) ----
$new_profile = upload_image_as_webp($photo, create_profile_path(), "profile_", $std_id);

if (!$new_profile || $new_profile === "extension_error") {
    fail("Unable to save the photo, please try again.", "upload_error");
}

// ---- Update the database ----
$saved = false;

try {
    mysqli_begin_transaction($conn);
    $saved = true;

    if ($scope === "result_and_profile" && !empty($student["profile"])) {
        $saved = keep_old_photo($conn, $std_id, $student["profile"]);
    }

    $saved = $saved && update_user_data3($conn, $table, "std_profile", "std_id", "term", "class", $new_profile, $std_id, $term, $class, "siss");

    if ($saved && $scope === "result_and_profile") {
        $saved = update_user_data($conn, "students", "profile", "std_id", $new_profile, $std_id, "si");
    }

    $saved = $saved && mysqli_commit($conn);
} catch (Throwable $e) {
    error_log("change_photo: " . $e->getMessage());
    $saved = false;
}

if (!$saved) {
    mysqli_rollback($conn);
    // The file is kept: if any table cannot roll back, a row may already point to it
    fail("Unable to update the records, please reload the page and check the photo.", "sql_error");
}

$message = $scope === "result_and_profile"
    ? "Result and profile photo updated ✓"
    : "Result photo updated ✓";

respond("success", $message, "none", ["profile" => $new_profile]);
