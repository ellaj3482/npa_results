<?php

$location = $_SERVER["HTTP_REFERER"] ?? "";
if(!$location){
    $location = "/home";
}

require $_SERVER["DOCUMENT_ROOT"]."/page_init.php";


/* ------------------------------------------------------------------
   Local helpers (prefixed cr_ so they cannot clash with functions.php)
------------------------------------------------------------------ */

if(!function_exists("cr_redirect")){

    function cr_redirect($path,$msg,$report){
        header("Location: ".$path."?msg_report=".rawurlencode($msg)."&report=".$report);
        die();
    }

    function cr_set_context($std_id,$class,$session,$term){
        $_SESSION["std_identity"] = $std_id;
        $_SESSION["std_class"] = $class;
        $_SESSION["session"] = $session;
        $_SESSION["term"] = $term;
        $_SESSION["updated_result"] = true;
    }

    // Runs a prepared SELECT and returns all rows, or false on failure
    function cr_fetch_all($conn,$sql,$types,...$params){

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

    // Subjects offered by one student = class subjects - removed + added
    function cr_student_subjects($classSubjects,$std){

        $subjects = $classSubjects;
        $added = convert_to_array($std["added_subjects"] ?? "");
        $removed = convert_to_array($std["removed_subjects"] ?? "");

        if($removed){
            $subjects = remove_from_array($removed,$subjects);
        }

        if($added){
            $subjects = merge_into_array($added,$subjects,"end",false);
        }

        return $subjects;
    }

    // Class-level part of result_signataries(): same for every student in the class,
    // so it is checked once. (The per-student comment check is done from preloaded rows.)
    function cr_class_signatories_ready($conn,$class){

        $cteach = collect_user_data($conn,"staffs","class_handling",$class,"s");
        $cteachSignature = $cteach["signature"] ?? "";

        $principal = collect_user_data($conn,"staffs","staff_cat","Principal","s");
        $principalSignature = $principal["signature"] ?? "";

        if(!$cteachSignature || !$principalSignature){
            return false;
        }

        $path = $_SERVER["DOCUMENT_ROOT"].'/images/staff/';

        if(!is_file($path.$cteachSignature) || !is_file($path.$principalSignature)){
            return false;
        }

        $nextTerm = collect_user_data($conn,"variables","type","Next Term Begins","s");
        $next_term = $nextTerm["value"] ?? "";
        $nextTermBegins = str_replace("/", "-", $next_term);

        $nextTimestamp = strtotime($nextTermBegins);
        $todayTimestamp = strtotime(date("d-m-Y"));

        if(empty($next_term) ||
            $nextTimestamp === false ||
            $nextTimestamp <= $todayTimestamp){

            return false;
        }

        return true;
    }

    /*
     * Loads everything the class needs in a handful of queries.
     * Returns:
     *   students       list of std ids in the class
     *   classSubjects  subject ids of the class
     *   pattern        assessment pattern (array)
     *   stdRows        [std_id => students row]
     *   resultRows     [std_id => results row]   (first row per student)
     *   subjectRows    [std_id => [subject => subject_records row]]
     *   posMap         [subject => [total => "1st"/"2nd"...]]  (ties share a position)
     *   subjectNames   [subject_id => name]
     */
    function cr_load_class_context($conn,$class,$term,$session,$resultTable,$subjectTable){

        $readError = "Could not read the results data, please try again";

        if(!preg_match('/^[A-Za-z0-9_]+$/',$resultTable) || !preg_match('/^[A-Za-z0-9_]+$/',$subjectTable)){
            cr_redirect("/upload_results","Invalid session selected","failed");
        }

        // class set (1 query)
        $class_set = collect_user_data3($conn,"class_set","session","term","class",$session,$term,$class,"sss");
        $students = convert_to_array($class_set["students"] ?? "");
        $classSubjects = convert_to_array($class_set["subjects"] ?? "");

        // assessment pattern (1 query)
        $Asspattern = collect_user_data2($conn,"variables","type","value","Class",$class,"ss");
        $pattern = convert_to_array($Asspattern["assessment_pattern"] ?? "");

        // students (1 query)
        $stdRows = [];
        $ids = array_values(array_unique(array_map("intval",$students)));

        if($ids){
            $rows = cr_fetch_all($conn,"SELECT std_id, surname, othernames, gender, added_subjects, removed_subjects
                                        FROM students WHERE std_id IN (".implode(",",$ids).")","");
            if($rows === false){
                cr_redirect("/upload_results",$readError,"failed");
            }
            foreach($rows as $r){
               $stdRows[$r["std_id"]] = $r;
            }
        }

        // result rows of this class (1 query) - first row per student wins
        $rows = cr_fetch_all($conn,"SELECT std_id, teacher_comment, principal_comment
                                    FROM $resultTable WHERE term=? AND class=? ORDER BY id ASC","ss",$term,$class);
        if($rows === false){
            cr_redirect("/upload_results",$readError,"failed");
        }
        $resultRows = [];
        foreach($rows as $r){
            if(!isset($resultRows[$r["std_id"]])){
                $resultRows[$r["std_id"]] = $r;
            }
        }

        // subject records of this class (1 query)
        $rows = cr_fetch_all($conn,"SELECT std_id, subject, ca1, ca2, ca3, ca4, exam, total
                                    FROM $subjectTable WHERE term=? AND class=?","ss",$term,$class);
        if($rows === false){
            cr_redirect("/upload_results",$readError,"failed");
        }
        $subjectRows = [];
        $totals = [];
        foreach($rows as $r){
            if(!isset($subjectRows[$r["std_id"]][$r["subject"]])){
                $subjectRows[$r["std_id"]][$r["subject"]] = $r;
            }
            // every row in the class counts for ranking, as before
            $totals[$r["subject"]][] = (float)$r["total"];
        }

        // position in each subject, ranked once (ties share the first position)
        $posMap = [];
        foreach($totals as $subjectId => $list){
            rsort($list);
            foreach($list as $i => $t){
                $key = (string)$t;
                if(!isset($posMap[$subjectId][$key])){
                    $posMap[$subjectId][$key] = format_position($i + 1);
                }
            }
        }

        // subject names (1 query)
        $rows = cr_fetch_all($conn,"SELECT id, value FROM variables WHERE type=?","s","Subject");
        if($rows === false){
            cr_redirect("/upload_results",$readError,"failed");
        }
        $subjectNames = [];
        foreach($rows as $r){
            $subjectNames[$r["id"]] = null_check($r["value"],"Unknown");
        }

        return [
            "students"      => $students,
            "classSubjects" => $classSubjects,
            "pattern"       => $pattern,
            "stdRows"       => $stdRows,
            "resultRows"    => $resultRows,
            "subjectRows"   => $subjectRows,
            "posMap"        => $posMap,
            "subjectNames"  => $subjectNames,
        ];
    }
}


/* ------------------------------------------------------------------
   1. Find the next student / record that still needs to be uploaded
------------------------------------------------------------------ */

if(isset($_GET["next_std_result"])){

    $class = trim($_GET["std_class"]);
    $term = trim($_GET["term"]);
    $session = trim($_GET["session"]);

    $resultTable = form_table_name("results_",$session);
    $subjectTable = form_table_name("subject_records_",$session);

    $ctx = cr_load_class_context($conn,$class,$term,$session,$resultTable,$subjectTable);

    $students = $ctx["students"];
    $pattern = $ctx["pattern"];

    if(!$students){
        cr_redirect("/upload_results","No students were found in $class","failed");
    }

    // students with no result row yet
    foreach($students as $std_id){

        if(!isset($ctx["resultRows"][$std_id])){

            cr_set_context($std_id,$class,$session,$term);

            $std = $ctx["stdRows"][$std_id] ?? [];
            $stdname = ($std["surname"] ?? "")." ".($std["othernames"] ?? "");

            cr_redirect("/edit_results","Add results for $stdname","success");
        }
    }

    // check which std has incomplete results
    foreach($students as $std_id){

        $std_dets = $ctx["stdRows"][$std_id] ?? [];
        $stdname = ($std_dets["surname"] ?? "")." ".($std_dets["othernames"] ?? "");

        $subjects = cr_student_subjects($ctx["classSubjects"],$std_dets);

        foreach($subjects as $subject){

            $subjectname = $ctx["subjectNames"][$subject] ?? "";
            $records = $ctx["subjectRows"][$std_id][$subject] ?? null;

            if(!$records){

                cr_set_context($std_id,$class,$session,$term);
                cr_redirect("/edit_results","Add $subjectname records for $stdname","success");
            }

            // some CAs may not have been uploaded
            foreach($pattern as $index => $maxca){

                $cakey = "ca".($index+1);

                if(!$records[$cakey]){

                    cr_set_context($std_id,$class,$session,$term);
                    cr_redirect("/edit_results","Add ".strtoupper($cakey)." $subjectname records for $stdname","success");
                }
            }

            // exam not uploaded yet
            $exam = null_check($records["exam"],0);

            if(!$exam){

                cr_set_context($std_id,$class,$session,$term);
                cr_redirect("/edit_results","Add $stdname's exam record for $subjectname.","success");
            }
        }
    }

    // check comments
    foreach($students as $std_id){

        $result = $ctx["resultRows"][$std_id] ?? [];
        $ppComm = $result["principal_comment"] ?? "";
        $cteachComm = $result["teacher_comment"] ?? "";

        if(!$ppComm || !$cteachComm){

            $std_dets = $ctx["stdRows"][$std_id] ?? [];
            $stdname = ($std_dets["surname"] ?? "")." ".($std_dets["othernames"] ?? "");

            cr_set_context($std_id,$class,$session,$term);

            $_SESSION["success_msg"] = "Add comments for $stdname. You may view the result first by clicking on the view button below the subjects input then return here to add your comments<br><br>
 <b>NB:</b> You must click on 'Done' button before overall average and positions can be calculated, it will also check if you have uploaded all your students results.";

            cr_redirect("/edit_results","Add comments for $stdname","success");
        }
    }

    // all results done
    cr_set_context($students[array_key_first($students)],$class,$session,$term);

    $_SESSION["success_msg"] = "Congratulations! <br> Your students' results have all been uploaded successfully. Please scroll down and click on 'Done' to calculate overall average and students' positions";

    cr_redirect("/edit_results","Upload completed","success");

}


/* ------------------------------------------------------------------
   2. Done with uploads: validate everything, then compile in one transaction
------------------------------------------------------------------ */

elseif(isset($_GET["done_with_uploads"])){

    $class = trim($_GET["std_class"]);
    $term = trim($_GET["term"]);
    $session = trim($_GET["session"]);

    $resultTable = form_table_name("results_",$session);
    $subjectTable = form_table_name("subject_records_",$session);

    $ctx = cr_load_class_context($conn,$class,$term,$session,$resultTable,$subjectTable);

    $students = $ctx["students"];
    $pattern = $ctx["pattern"];

    if(!$students){
        cr_redirect("/upload_results","No students were found in $class","failed");
    }

    $mintotal = minimum_total_score();

    $Inuse = collect_user_data($conn,"variables","type","grading_system_inuse","s");
    $gradeData = collect_table_data($conn,"grading_system","upper_limit DESC");
    $gradingSystem = [
        "grading_inuse" => $Inuse["value"] ?? "",
        "grade_data" => $gradeData
    ];

    // signatures / next-term date: once for the whole class
    $signatoriesReady = cr_class_signatories_ready($conn,$class);


    /* ---------- pass 1: validate the whole class (no database writes) ---------- */

    $plan = [];

    foreach($students as $std_id){

        $std_dets = $ctx["stdRows"][$std_id] ?? [];
        $stdname = ($std_dets["surname"] ?? "")." ".($std_dets["othernames"] ?? "");
        $gender = $std_dets["gender"] ?? "";

        $hisher = strtolower(switch_gender($gender,"possessive_adj"));
        $himher = strtolower(switch_gender($gender,"object"));

        $resRow = $ctx["resultRows"][$std_id] ?? null;

        // Published only if signatures, next-term date and both comments are in place
        $result_status = null;
        if($signatoriesReady && $resRow && $resRow["teacher_comment"] && $resRow["principal_comment"]){
            $result_status = "Published";
        }

        if(!$resRow){

            cr_set_context($std_id,$class,$session,$term);

            $_SESSION["error_msg"] = "You must upload results for all the students in your class. $stdname's records were not found, please upload $hisher records or remove $himher from the class.";

            cr_redirect("/edit_results","Please add results for $stdname","failed");
        }

        $subjects = cr_student_subjects($ctx["classSubjects"],$std_dets);

        $studentTotals = [];

        foreach($subjects as $subject){

            $subjectname = $ctx["subjectNames"][$subject] ?? "";
            $records = $ctx["subjectRows"][$std_id][$subject] ?? null;

            if(!$records){

                cr_set_context($std_id,$class,$session,$term);

                $_SESSION["error_msg"] = "You must upload results for all students in your class in all the subjects in their subject list. <br>$stdname's records for $subjectname was not found, please upload $hisher records or remove the subject from $hisher subject list.";

                cr_redirect("/edit_results","Please add $subjectname records for $stdname","failed");
            }

            $exam = null_check($records["exam"],0);
            $totalscore = null_check($records["total"],0);

            // some CAs may not have been uploaded
            foreach($pattern as $index => $maxca){

                $cakey = "ca".($index+1);

                if(!$records[$cakey]){

                    cr_set_context($std_id,$class,$session,$term);

                    $_SESSION["error_msg"] = "You must upload results for all the students in your class in all the subjects in their subject list. <br>$stdname's records for ".strtoupper($cakey)." $subjectname was not uploaded, please upload $hisher full records.";

                    cr_redirect("/edit_results","Please add ".strtoupper($cakey)." $subjectname records for $stdname","failed");
                }
            }

            // exam not uploaded yet
            if(!$exam){

                cr_set_context($std_id,$class,$session,$term);

                $_SESSION["error_msg"] = "You must upload results for all students in the class and for all subjects in their subject lists. <br>$stdname's exam record for $subjectname has not been uploaded. Please upload $hisher complete result records.";

                cr_redirect("/edit_results","Please upload $stdname's exam record for $subjectname.","failed");
            }

            // minimum total score
            if($totalscore < $mintotal){

                cr_set_context($std_id,$class,$session,$term);

                $_SESSION["error_msg"] = "The total score entered for $stdname in $subjectname is below the minimum allowed score of $mintotal. Please review and correct $hisher result entries.";

                cr_redirect("/edit_results","$stdname's total score for $subjectname is below the minimum allowed score.","failed");
            }

            $studentTotals[$subject] = $totalscore;
        }

        $plan[] = [
            "std_id" => $std_id,
            "status" => $result_status,
            "totals" => $studentTotals,
        ];
    }


    /* ---------- pass 2: write everything inside one transaction ---------- */

    mysqli_begin_transaction($conn);

    try{

        // statements are prepared once and re-executed for every row
        $updSubject = mysqli_prepare($conn,"UPDATE $subjectTable
                                            SET position=?, date_created=?, result_status=?
                                            WHERE std_id=? AND term=? AND class=? AND subject=?");

        $updResult = mysqli_prepare($conn,"UPDATE $resultTable
                                           SET subject_num=?, total_score=?, total_scorable=?, overall_average=?,
                                               overall_grade=?, general_remark=?, date_created=?, result_status=?
                                           WHERE std_id=? AND term=? AND class=?");

        if(!$updSubject || !$updResult){
            throw new Exception("Could not prepare statements");
        }

        $posInsubject = null; $status = null; $sid = null; $subjectId = null;

        // position s, date_created s, result_status s, std_id i, term s, class s, subject s
        // (the original had 'i' one place too early, on result_status instead of std_id)
        mysqli_stmt_bind_param($updSubject,"sssisss",$posInsubject,$DayDateTime,$status,$sid,$term,$class,$subjectId);

        $subjectNum = null; $overallscore = null; $totalscoreable = null; $overallaverage = null;
        $overallgrade = null; $remark = null;

        mysqli_stmt_bind_param($updResult,"iiisssssiss",$subjectNum,$overallscore,$totalscoreable,$overallaverage,
                               $overallgrade,$remark,$DayDateTime,$status,$sid,$term,$class);

        foreach($plan as $p){

            $sid = $p["std_id"];
            $status = $p["status"];

            // subject positions (already ranked in memory)
            foreach($p["totals"] as $subjectId => $total){

                $posInsubject = $ctx["posMap"][$subjectId][(string)(float)$total] ?? null;

                if(!mysqli_stmt_execute($updSubject)){
                    throw new Exception("Subject update failed");
                }
            }

            // overall average (reset for every student so nothing carries over)
            $subjectNum = null; $overallscore = null; $totalscoreable = null;
            $overallaverage = null; $overallgrade = null; $remark = null;

            $totalscores = array_values($p["totals"]);

            if($totalscores){

                $subjectNum = count($totalscores);
                $overallscore = array_sum($totalscores);
                $overallaverage = round($overallscore/$subjectNum,2);
                $totalscoreable = $subjectNum*100;

                if($overallaverage){
                    $gradeRemark = result_grades($overallaverage,$gradingSystem);
                    $overallgrade = $gradeRemark["grade"] ?? null;
                    $remark = $gradeRemark["remark"] ?? null;
                }
            }

            if(!mysqli_stmt_execute($updResult)){
                throw new Exception("Result update failed");
            }
        }

        mysqli_stmt_close($updSubject);
        mysqli_stmt_close($updResult);

        // position in class (same ranking as pos_in_class: ties share a position)
        $rows = cr_fetch_all($conn,"SELECT std_id, overall_average, position_inclass
                                    FROM $resultTable
                                    WHERE term=? AND class=?
                                    ORDER BY overall_average DESC, std_id ASC","ss",$term,$class);

        if($rows === false){
            throw new Exception("Could not read averages");
        }

        $firstIndex = [];
        foreach($rows as $i => $r){
            $key = (string)(float)$r["overall_average"];
            if(!isset($firstIndex[$key])){
                $firstIndex[$key] = $i + 1;
            }
        }

        $updPos = mysqli_prepare($conn,"UPDATE $resultTable SET position_inclass=? WHERE std_id=? AND term=? AND class=?");

        if(!$updPos){
            throw new Exception("Could not prepare class position update");
        }

        $position = null; $posStd = null;
        mysqli_stmt_bind_param($updPos,"siss",$position,$posStd,$term,$class);

        foreach($rows as $r){

            $position = format_position($firstIndex[(string)(float)$r["overall_average"]]);

            // only write when the position actually changed
            if($r["position_inclass"] !== $position){

                $posStd = $r["std_id"];

                if(!mysqli_stmt_execute($updPos)){
                    throw new Exception("Class position update failed");
                }
            }
        }

        mysqli_stmt_close($updPos);

        mysqli_commit($conn);

    }
    catch(Throwable $e){

        mysqli_rollback($conn);

        cr_redirect("/upload_results","Compilation failed and nothing was saved, please try again","failed");
    }

    // finish...
    $msg = "$class results compilation has been completed successfully";
    cr_redirect("/upload_results",$msg,"success");

}

else{

    header("Location: $location");
    die();

}
