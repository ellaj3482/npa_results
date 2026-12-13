<?php


$location = $_SERVER["HTTP_REFERER"] ?? "";
if(!$location){
    $location = "/home";
}


/* ------------------------------------------------------------------
   Local helpers (prefixed ur_ so they cannot clash with other files)
------------------------------------------------------------------ */

if(!function_exists("ur_clean_location")){

    // Removes old msg_report / report values (and any #fragment) from the referer
    function ur_clean_location($url){

        $hash = strpos($url,"#");
        if($hash !== false){
            $url = substr($url,0,$hash);
        }

        $q = strpos($url,"?");
        if($q === false){
            return $url;
        }

        $path = substr($url,0,$q);
        parse_str(substr($url,$q+1),$params);
        unset($params["msg_report"],$params["report"]);

        $qs = http_build_query($params);

        return $path.($qs ? "?".$qs : "");
    }

    function ur_redirect($location,$msg,$report){

        $sep = (strpos($location,"?") !== false) ? "&" : "?";

        header("Location: ".$location.$sep."msg_report=".rawurlencode($msg)."&report=".$report);
        die();
    }

    function ur_add_error($message){

        if(isset($_SESSION["error_msg"])){
            $_SESSION["error_msg"] .= "<br>".$message;
        }
        else{
            $_SESSION["error_msg"] = $message;
        }
    }

    // Runs a prepared SELECT and returns all rows, or false on failure
    function ur_fetch_all($conn,$sql,$types,...$params){

        $stmt = mysqli_prepare($conn,$sql);
        if(!$stmt){
            return false;
        }

        if($types !== ""){
            mysqli_stmt_bind_param($stmt,$types,...$params);
        }

        if(!mysqli_stmt_execute($stmt)){
            mysqli_stmt_close($stmt);
            return false;
        }

        $res = mysqli_stmt_get_result($stmt);
        $rows = [];
        while($row = mysqli_fetch_assoc($res)){
            $rows[] = $row;
        }

        mysqli_free_result($res);
        mysqli_stmt_close($stmt);

        return $rows;
    }

    /*
     * Turns a posted score into a whole number.
     * Returns [valid, value]:  ""  -> [true,0] (blank)
     *                          "7" -> [true,7]
     *                          "abc" or "7.5" -> [false,0]
     */
    function ur_parse_score($raw){

        if(is_array($raw)){
            return [false,0];
        }

        $raw = trim((string)$raw);

        if($raw === ""){
            return [true,0];
        }

        if(!is_numeric($raw)){
            return [false,0];
        }

        $number = (float)$raw;

        if($number != floor($number)){
            return [false,0];
        }

        // keep absurd values from overflowing; the range check will reject them
        if($number > 1000){
            $number = 1000;
        }
        elseif($number < -1000){
            $number = -1000;
        }

        return [true,(int)$number];
    }
}


if($_SERVER["REQUEST_METHOD"] == "POST"){

require $_SERVER["DOCUMENT_ROOT"]."/page_init.php";

if(isset($_POST["submit-ass-records"])){

  $cleanLocation = ur_clean_location($location);

  // GENERAL INFORMATION
  $std_id     = trim($_POST['std_id'] ?? "");
  $class      = trim($_POST['std_class'] ?? "");
  $session    = trim($_POST['session'] ?? "");
  $term       = trim($_POST['term'] ?? "");
  $staff_id   = trim($_POST['staff_id'] ?? "");
  $uploader   = trim($_POST['uploader'] ?? "");
  $ct_cmt     = trim($_POST["ct_cmt"] ?? "");
  $pp_cmt     = trim($_POST["pp_cmt"] ?? "");

  $staff_cat = $_SESSION["staff_cat"] ?? "";
  $cteach = collect_user_data($conn,"staffs","class_handling",$class,"s");
  $cteacher = $cteach["staff_id"] ?? "";

  $ass = collect_user_data2($conn,"variables","type","value","Class",$class,"ss");
  $classCat = $ass["classification"] ?? "";
  $pattern = $ass["assessment_pattern"] ?? "";

  $sucmsg = ""; $errmsg = "";
  $_SESSION["std_identity"] = $std_id;
  $_SESSION["std_class"] = $class;
  $_SESSION["session"] = $session;
  $_SESSION["term"] = $term;
  $_SESSION["updated_result"] = true;


  if(!$staff_cat){

     header("Location: /home?msg_report=Please login to continue&report=failed");
     die();

  }

  if(!in_array($staff_cat, $authorized) && $staff_id != $cteacher && $staff_id != $uploader){

     $msg = "You can only upload results against your class";
     header("Location: /upload_results?msg_report=".rawurlencode($msg)."&report=failed");
     die();

  }

  //check result lock
  if(result_lock($term,$session)){

     $_SESSION["error_msg"]="Result lock is activated, so you cannot modify results of previous terms or sessions. If it is absolutely necessary, please ask the ICT Director or the Principal to deactivate Result Lock.";

     header("Location: $cleanLocation");
     die();

  }

  $subjectTableName = form_table_name("subject_records_",$session);
  $resultTableName = form_table_name("results_",$session);

  if(!preg_match('/^[A-Za-z0-9_]+$/',$subjectTableName) || !preg_match('/^[A-Za-z0-9_]+$/',$resultTableName)){

     ur_redirect($cleanLocation,"Invalid session selected","failed");

  }

  // rating limits (P3: defined once, used for development and skills)
  $minrating = 5; $maxrating = 10;

  // only these columns can ever be written from the development / skills inputs
  $ratingColumns = [
      "activeness","attendance","punctuality","self_control","honesty","humility",
      "leadership","hand_writing","fluency","musical_skills","sports"
  ];

  // current result row of this student (1 query)
  $rows = ur_fetch_all($conn,"SELECT * FROM $resultTableName WHERE std_id=? AND term=? AND class=? ORDER BY id ASC LIMIT 1","iss",$std_id,$term,$class);
  if($rows === false){
     ur_redirect($cleanLocation,"Could not read the saved results, please try again","failed");
  }
  $resultRow = $rows ? $rows[0] : null;


  /* ---------- SUBJECT RESULTS: plan what has to be written ---------- */

  $plannedInserts = [];
  $plannedUpdates = [];
  $rowErrors = 0;

  if(isset($_POST['subject_id']) && is_array($_POST['subject_id'])){

     $minscore = minimum_total_score();
     $Inuse = collect_user_data($conn,"variables","type","grading_system_inuse","s");
     $gradeData = collect_table_data($conn,"grading_system","upper_limit DESC");
     $gradingSystem = [
         "grading_inuse" => $Inuse["value"] ?? "",
         "grade_data" => $gradeData
     ];

     $ca_list = explode(':', $pattern);

     // this student's saved subject rows (1 query)
     $rows = ur_fetch_all($conn,"SELECT subject, ca1, ca2, ca3, ca4, exam, total, grade, remark FROM $subjectTableName WHERE std_id=? AND term=? AND class=?","iss",$std_id,$term,$class);
     if($rows === false){
        ur_redirect($cleanLocation,"Could not read the saved results, please try again","failed");
     }

     $existing = [];
     foreach($rows as $r){
        if(!isset($existing[$r["subject"]])){
           $existing[$r["subject"]] = $r;
        }
     }

     $fields = ["ca1","ca2","ca3","ca4","exam"];

     foreach($_POST['subject_id'] as $index => $subject_id){

        // read and check every posted box (P4). A bad box is skipped and reported;
        // the good boxes of the same subject are still saved.
        $posted = [];
        $issues = [];
        $maxexam = 100 - array_sum($ca_list);

        foreach($fields as $field){

           $label = ($field == "exam") ? "Exam" : strtoupper($field);

           $parsed = ur_parse_score($_POST[$field][$index] ?? "");

           if(!$parsed[0]){
              $issues[] = "$label must be a whole number";
              $posted[$field] = 0;
              continue;
           }

           $value = $parsed[1];

           if($value !== 0){

              if($field == "exam"){
                 $min = 10;
                 $max = $maxexam;
              }
              else{
                 $caIndex = (int)substr($field,2) - 1;   // ca1 -> 0
                 $min = 1;
                 $max = (isset($ca_list[$caIndex]) && is_numeric($ca_list[$caIndex])) ? (int)$ca_list[$caIndex] : null;
              }

              if($max !== null && ($value < $min || $value > $max)){
                 $issues[] = "$label must be between $min and $max";
                 $value = 0;
              }
           }

           $posted[$field] = $value;
        }

        if($issues){

           $subject_name = get_subject_name($subject_id);

           ur_add_error("<b>$subject_name</b>: ".implode("; ",$issues).". These entries were not saved.");
           $rowErrors++;
        }

        // every box blank: nothing to save for this subject
        $allBlank = true;
        foreach($fields as $field){
           if($posted[$field] !== 0){
              $allBlank = false;
           }
        }

        if($allBlank){
           continue;
        }

        // merge: a posted value above 0 wins, otherwise the saved value stays
        $stored = $existing[$subject_id] ?? null;
        $merged = [];

        foreach($fields as $field){

           if($posted[$field] > 0){
              $merged[$field] = $posted[$field];
           }
           elseif($stored){
              $merged[$field] = (int)$stored[$field];
           }
           else{
              $merged[$field] = 0;
           }
        }

        $total = $merged["ca1"] + $merged["ca2"] + $merged["ca3"] + $merged["ca4"] + $merged["exam"];

        if($merged["exam"] > 0 && $total < $minscore){

           $subject_name = get_subject_name($subject_id);

           ur_add_error("Scores for <b>$subject_name</b> were not updated; total score must not be less than <b>$minscore</b>. Please adjust the scores and click Update again.");
           $rowErrors++;
           continue;
        }

        if($total > 100){

           $subject_name = get_subject_name($subject_id);

           ur_add_error("Scores for <b>$subject_name</b> were not updated; total score must not be more than <b>100</b>. Please adjust the scores and click Update again.");
           $rowErrors++;
           continue;
        }

        $grade = "";
        $remark = "";

        if($total > 0){
           $gradeRemark = result_grades($total,$gradingSystem);
           $grade = $gradeRemark["grade"] ?? "";
           $remark = $gradeRemark["remark"] ?? "";
        }

        $plan = [
           "subject" => $subject_id,
           "ca1" => $merged["ca1"],
           "ca2" => $merged["ca2"],
           "ca3" => $merged["ca3"],
           "ca4" => $merged["ca4"],
           "exam" => $merged["exam"],
           "total" => $total,
           "grade" => $grade,
           "remark" => $remark,
        ];

        if($stored){

           // write only when something really differs from what is saved
           $same = true;

           foreach($fields as $field){
              if((int)$stored[$field] !== $merged[$field]){
                 $same = false;
              }
           }

           if((int)$stored["total"] !== $total ||
              (string)$stored["grade"] !== (string)$grade ||
              (string)$stored["remark"] !== (string)$remark){
              $same = false;
           }

           if(!$same){
              $plannedUpdates[] = $plan;
           }
        }
        else{
           $plannedInserts[] = $plan;
        }
     }
  }


  /* ---------- COMMENTS and RATINGS ---------- */

  $updateData = [];

  if($pp_cmt){
     $updateData["principal_comment"] = $pp_cmt;
  }

  if($ct_cmt){
     $updateData["teacher_comment"] = $ct_cmt;
  }

  foreach(["development","skills"] as $group){

     if(isset($_POST[$group]) && is_array($_POST[$group])){

        foreach($_POST[$group] as $name => $rating){

           $rating = is_array($rating) ? "" : trim((string)$rating);

           if($rating){

              $name = strtolower(trim((string)$name));
              $safeName = htmlspecialchars($name);

              if(!in_array($name,$ratingColumns,true)){
                 $errmsg .= "<br>$safeName is not a recognised rating";
              }
              elseif(is_numeric($rating)){

                 if($rating >= $minrating && $rating <= $maxrating){
                    $updateData[$name] = $rating;
                 }
                 else{
                    $errmsg .= "<br>$safeName rating must be between $minrating and $maxrating";
                 }
              }
              else{
                 $errmsg .= "<br>$safeName rating must be a number";
              }
           }
        }
     }
  }

  // keep only comments / ratings that differ from what is saved
  if($resultRow){

     foreach($updateData as $column => $value){
        if(array_key_exists($column,$resultRow) && (string)$resultRow[$column] === (string)$value){
           unset($updateData[$column]);
        }
     }
  }


  /* ---------- WRITE everything in one transaction ---------- */

  $inserted = 0;
  $updated = 0;
  $resultChanged = false;

  $needWrites = ($plannedInserts || $plannedUpdates || !$resultRow || $updateData);

  if($needWrites){

     mysqli_begin_transaction($conn);

     try{

        if($plannedInserts){

           $ins = mysqli_prepare($conn,"INSERT INTO $subjectTableName
              (staff_id, std_id, term, class, class_cat, subject, ca1, ca2, ca3, ca4, exam, total, position, grade, remark, result_status, date_created)
              VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");

           if(!$ins){
              throw new Exception("Could not prepare subject insert");
           }

           $pSubject = null; $pCa1 = 0; $pCa2 = 0; $pCa3 = 0; $pCa4 = 0; $pExam = 0; $pTotal = 0;
           $pPos = null; $pGrade = ""; $pRemark = ""; $pStatus = "Unpublished";

           mysqli_stmt_bind_param($ins,"iissssiiiiiisssss",$uploader,$std_id,$term,$class,$classCat,$pSubject,
                                  $pCa1,$pCa2,$pCa3,$pCa4,$pExam,$pTotal,$pPos,$pGrade,$pRemark,$pStatus,$DayDateTime);

           foreach($plannedInserts as $p){

              $pSubject = $p["subject"];
              $pCa1 = $p["ca1"]; $pCa2 = $p["ca2"]; $pCa3 = $p["ca3"]; $pCa4 = $p["ca4"];
              $pExam = $p["exam"]; $pTotal = $p["total"];
              $pGrade = $p["grade"]; $pRemark = $p["remark"];

              if(!mysqli_stmt_execute($ins)){
                 throw new Exception("Subject insert failed");
              }

              $inserted++;
           }

           mysqli_stmt_close($ins);
        }

        if($plannedUpdates){

           $upd = mysqli_prepare($conn,"UPDATE $subjectTableName
              SET ca1=?, ca2=?, ca3=?, ca4=?, exam=?, total=?, grade=?, remark=?
              WHERE std_id=? AND term=? AND class=? AND subject=?");

           if(!$upd){
              throw new Exception("Could not prepare subject update");
           }

           $uCa1 = 0; $uCa2 = 0; $uCa3 = 0; $uCa4 = 0; $uExam = 0; $uTotal = 0;
           $uGrade = ""; $uRemark = ""; $uSubject = null;

           mysqli_stmt_bind_param($upd,"iiiiiississs",$uCa1,$uCa2,$uCa3,$uCa4,$uExam,$uTotal,$uGrade,$uRemark,
                                  $std_id,$term,$class,$uSubject);

           foreach($plannedUpdates as $p){

              $uCa1 = $p["ca1"]; $uCa2 = $p["ca2"]; $uCa3 = $p["ca3"]; $uCa4 = $p["ca4"];
              $uExam = $p["exam"]; $uTotal = $p["total"];
              $uGrade = $p["grade"]; $uRemark = $p["remark"];
              $uSubject = $p["subject"];

              if(!mysqli_stmt_execute($upd)){
                 throw new Exception("Subject update failed");
              }

              $updated++;
           }

           mysqli_stmt_close($upd);
        }

        // new result identity row
        if(!$resultRow){

           $profile = get_std_profile($conn,$std_id);

           $idIns = mysqli_prepare($conn,"INSERT INTO $resultTableName
              (staff_id, std_id, std_cat, std_profile, term, class, result_status, date_created)
              VALUES (?,?,?,?,?,?,?,?)");

           if(!$idIns){
              throw new Exception("Could not prepare result insert");
           }

           $idStatus = "Unpublished";

           mysqli_stmt_bind_param($idIns,"iissssss",$uploader,$std_id,$classCat,$profile,$term,$class,$idStatus,$DayDateTime);

           if(!mysqli_stmt_execute($idIns)){
              throw new Exception("Result insert failed");
           }

           mysqli_stmt_close($idIns);
           $resultChanged = true;
        }

        // comments and ratings
        if($updateData){

           $conditions = [
              "std_id" => $std_id,
              "term" => $term,
              "class" => $class,
           ];

           $update = new_update_user_data($conn,$resultTableName,$updateData,$conditions,null,false);

           if(!$update){
              throw new Exception("Result update failed");
           }

           $resultChanged = true;
        }

        mysqli_commit($conn);

     }
     catch(Throwable $e){

        mysqli_rollback($conn);

        $inserted = 0;
        $updated = 0;
        $resultChanged = false;

        $errmsg .= "<br>Error saving Results, please try again";
     }
  }

  $changes = $inserted + $updated + ($resultChanged ? 1 : 0);


  /* ---------- REDIRECT with an honest message (P6, P7) ---------- */

  if($errmsg){

     if(!isset($_SESSION["error_msg"])){
        $_SESSION["error_msg"] = "Error:";
     }

     $_SESSION["error_msg"] .= $errmsg;

     ur_redirect($cleanLocation,"Error uploading result, please try again","failed");

  }
  elseif($rowErrors > 0 && $changes == 0){

     ur_redirect($cleanLocation,"No changes were saved. Please correct the entries and try again","failed");

  }
  else{

     if($inserted > 0){
        $sucmsg = "Results saved successfully";
     }
     elseif($changes > 0){
        $sucmsg = "Results updated successfully";
     }
     else{
        $sucmsg = "No changes to save";
     }

     ur_redirect($cleanLocation,$sucmsg,"success");
  }

}
else{

  if(!isset($_SESSION["error_msg"])){
     $_SESSION["error_msg"] = "Error:";
  }

  $_SESSION["error_msg"] .= "<br>Unrecognized button name";

  header("Location: $location");
  die();

}

}
else{

  header("Location: $location");
  die();

}
