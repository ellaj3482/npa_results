<?php

$string = $_SERVER["HTTP_REFERER"];
$location = extract_query_string($string);

if(!$location){
    $location = "/home";
}

if($_SERVER["REQUEST_METHOD"] == "POST"){
  $root = $_SERVER["DOCUMENT_ROOT"];
 require $root.'/page_init.php';
  
  $staff_id = $_SESSION["staff_id"];
  $staff_cat = $_SESSION["staff_cat"];

if(!$staff_id || !$staff_cat){
    
  $_SESSION["error_msg"] ="*Please login to continue !";  
    header("Location:$location");
    die();   
    
}
else{
  
  $authorized[] = $teacher;
 
if(in_array($staff_cat, $authorized)){
    
 if(isset($_POST["submit-upd-session"])){
   
$session = trim($_POST["session"] ?? "");
$term = trim($_POST["term"] ?? "");
$next_term_date = trim($_POST["next-term"] ?? "");

$next_term = "";
if (!empty($next_term_date)) {
    $nextTermTimestamp = strtotime($next_term_date);

    if ($nextTermTimestamp === false) {
        $_SESSION["error_msg"] = "Please choose a valid next-term date.";
        header("Location: $location");
        exit;
    }

    // Extract the years from the academic session.
    if (preg_match('/^(\d{4})(?:\/(\d{4}))?$/', $session, $matches)) {

        $firstYear = (int) $matches[1];
        $secondYear = !empty($matches[2])
            ? (int) $matches[2]
            : $firstYear + 1;

        // Ensure the session years are consecutive.
        if ($secondYear !== $firstYear + 1) {
       $_SESSION["error_msg"] = "Invalid academic session.";
            header("Location: $location");
            exit;
        }

        $nextTermYear = (int) date("Y", $nextTermTimestamp);

        if (
            $nextTermYear < $firstYear ||
            $nextTermYear > $secondYear
        ) {
            $_SESSION["error_msg"] =
                "Next-term date must fall within the academic session years.";

            header("Location: $location");
            exit;
        }

        $next_term = date("d/m/Y", $nextTermTimestamp);

    } else {

        $_SESSION["error_msg"] = "Invalid academic session.";
        header("Location: $location");
        exit;
    }
}
 
  $curSession = "Current Session";
  $curTerm = "Current Term";
  $NextTerm = "Next Term Begins";
  $termSession = $term." ".$session;
  $prevSession = get_current_session();
  
 
 if($prevSession["term"] === $term && $prevSession["session"] === $session){
  
  $_SESSION["error_msg"] ="Current term and session was already set to your selection, please check your selection and try again";  
    
    header("Location:$location");
    die();  
     
 } 
  
require 'create_tables.php';

$resultTable = create_result_table($conn, $resultTableDetails);

$subjectTable = create_result_table($conn, $subjectTableDetails);

$classSetTable = create_result_table($conn, $classSetTableDetails);


if($resultTable && $subjectTable && $classSetTable){

$tbmsg = "Database tables were also created successfully";
    
  if(check_exist($conn,"variables","type",$curSession,"s")){
     
  $upd1 = update_user_data($conn,"variables","value","type",$session,$curSession,"ss");  
     
 }
 else{
  
  $insertData1 = [
     "conn" => $conn,
     "table" => "variables",
     "cols" => ['type','value','classification'],
     "vals" => [$curSession,$session,"General"],
     "params" => "sss"
     
     ];
 
$insert1 = insert_user_data($insertData1);

 if($insert1["status"] == "success"){
     
  $upd1 = true;    
  }
 }
 
 
 if(check_exist($conn,"variables","type",$curTerm,"s")){
     
  $upd2 = update_user_data($conn,"variables","value","type",$term,$curTerm,"ss");  
     
 }
 else{
  
  $insertData2 = [
     "conn" => $conn,
     "table" => "variables",
     "cols" => ['type','value','classification'],
     "vals" => [$curTerm,$term,"General"],
     "params" => "sss"
     
     ];
 
 $insert2 = insert_user_data($insertData2);

 if($insert2["status"] == "success"){
     
  $upd2 = true;    
  }
 }
 
 if(check_exist2($conn,"variables","type","classification",$NextTerm,$termSession,"ss")){
     
  $upd3 = update_user_data2($conn,"variables","value","type","classification",$next_term,$NextTerm,$termSession,"sss");  
     
 }
 else{
  
  $insertData3 = [
     "conn" => $conn,
     "table" => "variables",
     "cols" => ['type','value','classification'],
     "vals" => [$NextTerm,$next_term,$termSession],
     "params" => "sss"
     
     ];
 
$insert3 = insert_user_data($insertData3);

 if($insert3["status"] == "success"){
     
  $upd3 = true;    
  }
 }

 
 if($upd1 && $upd2 && $upd3){
//mark SS as graduated if its a new session 
 $graduated = graduateSS3($conn,$prevSession,$session,$term); 

  $msg = "Session updated successfully";
    header("Location:/home?msg_report=".$msg."&report=suc");
    die();  
 }
 else{
     
  $_SESSION["error_msg"] = $insert1["message"].", ".$insert2["message"].", ".$insert3["message"];  
    header("Location:$location");
    die();    
     
   }

}
else{
//could not create result table
 
   $_SESSION["error_msg"] = "Session not updated.<br>Error: Database tables for $session results could not be created, please try again. <br>If this error persist, please consult the developer of this system.";  
    header("Location:$location");
    die();
 
    
   }
 }
  
elseif(isset($_POST["submit-add-class"])){
   
  $class =  normalizeClass(trim(htmlspecialchars($_POST["class"],ENT_QUOTES,'UTF-8')));
  $classCat = trim(htmlspecialchars($_POST["class-cat"],ENT_QUOTES,'UTF-8'));
  $pattern = trim(htmlspecialchars($_POST["pattern"],ENT_QUOTES,'UTF-8'));
 $ignoreValidation = trim($_POST["ignore-validation"]);
 
  $type = "Class";
  
if(!validateClass($class,$ignoreValidation)) {
    
   $_SESSION["error_msg"] ="* Please specify a valid class";  
    header("Location:$location");
    die();   
}
elseif(strlen($class) >= 20){

    $_SESSION["error_msg"] ="*Class name too long, You may consider using abbreviation";  
    header("Location:$location");
    die();  
    
}

else{
    
 if(check_exist2($conn,"variables","type","value",$type,$class,"ss")){
     
 if(update_user_data2($conn,"variables","classification","type","value",$classCat,$type,$class,"sss")){
  
  update_user_data2($conn,"variables","assessment_pattern","type","value",$pattern,$type,$class,"sss");  
   
   
   $msg = "Class updated successfully";
 $location.="&msg_report=$msg&report=suc";
    header("Location:$location");
    die();     
     
 } 
else{
  $_SESSION["error_msg"] ="*failed to update $class, Please try again";  
    header("Location:$location");
    die();   
    
  }     
 }     
else{
    
  $insertData = [
     "conn" => $conn,
     "table" => "variables",
     "cols" => ['type','value','classification','assessment_pattern'],
     "vals" => [$type,$class,$classCat,$pattern],
     "params" => "ssss"
     
     ];
 
 $insert = insert_user_data($insertData);

 if($insert["status"] == "success"){
     
     $msg = "$class added successfully";
   
    $location.="&msg_report=$msg&report=suc";
    header("Location:$location");
    die(); 
 
  }   
 else{
  
   $_SESSION["error_msg"] = "failed to add $class, ". $insert["message"];  
    header("Location:$location");
    die();   
      }  
    }
  }
} 
  
 elseif(isset($_POST["submit-add-subject"])){
   
$subject =  ucwords(strtolower(trim($_POST["subject"])));
$subjectCode = strtoupper(trim($_POST["subject_code"]));

$subjectCat = trim($_POST["subject-cat"]);
 $btnValue = trim($_POST["submit-add-subject"]);
  $type = "Subject";
 
if(strpos($subject,".") && strlen($subject) <= 7){
  $subject = strtoupper($subject);
}
  
  

if ($subject === '' || preg_match('/\d/', $subject)) {

    $_SESSION["error_msg"] = "*Please enter a valid Subject";
    header("Location:$location");
    die();

} elseif (mb_strlen($subject) >= 100) {

    $_SESSION["error_msg"] = "*Subject name too long, You may consider using abbreviation";
    header("Location:$location");
    die();

} elseif ($subjectCode !== '' && mb_strlen($subjectCode) >= 5) {

    $_SESSION["error_msg"] = "*Subject code too long, You may consider using 3 - 4 letters of the subject name.";
    header("Location:$location");
    die();

} elseif ($subjectCode !== '' && preg_match('/\d/', $subjectCode)) {

    $_SESSION["error_msg"] = "*Please enter a valid Subject code";
    header("Location:$location");
    die();

}

else{
    
 if($btnValue == "upd-subject-name"){
   $subjectId = $_POST["subj_id"];
    $updmsg = "No changes was made";
  if($subjectId){
   $subjdet = collect_user_data2($conn,"variables","id","type",$subjectId,$type,"is");
   $old_subject = $subjdet["value"];
   $old_cat = $subjdet["classification"];
    $old_subjectCode = $subjdet["abbreviation"];
    
 if($subject && $subject !== $old_subject){
  
  update_user_data2($conn,"variables","value","id","type",$subject,$subjectId,$type,"sis");
  
 $updmsg = "Subject updated successfully";
   }
   
   if($subjectCode && $subjectCode !== $old_subjectCode){
  
  update_user_data2($conn,"variables","abbreviation","id","type",$subjectCode,$subjectId,$type,"sis");
  
 $updmsg = "Subject code updated successfully";
   } 
   
   
  if($subjectCat && $subjectCat !== $old_cat){
  
 update_user_data2($conn,"variables","classification","id","type",$subjectCat,$subjectId,$type,"sis");
  
 $updmsg = "Subject updated successfully";
   } 
  }

$_SESSION["success_msg"] = $updmsg;
  
  header("Location:$location");
    die(); 

 }
 else{
     
  if(check_exist2($conn,"variables","type","value",$type,$subject,"ss")){
     
 $_SESSION["error_msg"] = "$subject already exist";

   header("Location:$location");
    die();
 }    
else{
   
  if(!$subjectCode){
  $subjectCode = strtoupper(substr(preg_replace('/[^a-z]/i', '', $subject), 0, 3));    
  }
   
  $insertData = [
     "conn" => $conn,
     "table" => "variables",
     "cols" => ['type','value','classification','abbreviation'],
     "vals" => [$type,$subject,$subjectCat,$subjectCode],
     "params" => "ssss"
     
     ];
 
 $insert = insert_user_data($insertData);

 if($insert["status"] == "success"){
     
     $msg = "$subject added successfully";
   
$msg_report = [
    "msg_report" => $msg,
    "report" => "success",
    "add_new_subject" => "true"
];

header('Location: /add_new?'.http_build_query($msg_report)); 
 die();
 
  }   
 else{
  
   $_SESSION["error_msg"] = "failed to add $subject, ". $insert["message"];  
    header("Location:$location");
    die();   
      }  
    }
    
    }
  }
} 
   
 elseif(isset($_POST["submit-appoint-role"])){
  if(in_array($staff_cat,$appointers)){
      
 $staff =  ucwords(trim(htmlspecialchars($_POST["staff"],ENT_QUOTES,'UTF-8')));
  $role= trim(htmlspecialchars($_POST["role"],ENT_QUOTES,'UTF-8'));
  $duplicableRoles = [
      "ICT Director",
      "Asst. ICT Director",
      "Teacher",
      "Asst. Teacher",
      "Exam Officer",
      "Asst. Exam Officer",
      
      ];
 
  if(!$staff || !$role){
       
   $_SESSION["error_msg"] ="Empty data input";  
    header("Location:$location");
    die();    
      
  }
  
elseif(!check_exist($conn,"staffs","staff_id",$staff,"i")){
 
  $_SESSION["error_msg"] ="Invalid Staff";  
    header("Location:$location");
    die();    
    
}
 elseif($role === $dirgen){
 
   $_SESSION["error_msg"] ="Cannot assign the selected role to a staff";  
    header("Location:$location");
    die();    
    
} 

 elseif(check_exist2($conn,"staffs","staff_id","staff_cat",$staff,$dirgen,"is")){
 
   $_SESSION["error_msg"] ="Cannot assign role to the selected staff";  
    header("Location:$location");
    die();    
    
}

 elseif(check_exist($conn,"staffs","staff_cat",$role,"s") && !in_array($role,$duplicableRoles)){

 $staff_det = collect_user_data($conn,"staffs","staff_cat",$role,"s");

$staffName = $staff_det["title"]." ".$staff_det["surname"]." ".$staff_det["othernames"];
$Id = $staff_det["staff_id"];

 if($Id == $staff){
    
   $_SESSION["error_msg"] ="The role of $role had already been assigned to $staffName, make another appointment instead !";  
    header("Location:$location");
    die(); 
     
 } 
 
 $_SESSION["re-assign"] =true;
 $_SESSION["staff"] = $staff;
 $_SESSION["role"] = $role;
 $_SESSION["prev_holder"] = $Id;
 
   $_SESSION["success_msg"] ='The role of '.$role.' had already been assigned to '.$staffName.', do you want to re-assign it? <br>
   <a href="/add_new?re-assign-role" id="re-assign-role">Yes, Re-assign '.$role.'</a>';  
    header("Location:$location");
    die();    
    
}

 else{
      
 //all conditions satisfied 
 
 if(update_user_data($conn,"staffs","staff_cat","staff_id",$role,$staff,"si")){
     
//notify staff  
$appt_det = collect_user_data($conn,"staffs","staff_id",$staff_id,"i");
$apptName = $appt_det["title"]." ".$appt_det["surname"]." ".$appt_det["othernames"];


$staff_det = collect_user_data($conn,"staffs","staff_id",$staff,"i");
$staffName = $staff_det["title"]." ".$staff_det["surname"]." ".$staff_det["othernames"];
 $email = $staff_det["email"];
  $site = ucwords(strtolower($site));
 $subject = "New Role Appointment";
$body = "

We're pleased to inform you that you have been assigned to a new role on <strong>$site</strong> Result Platform.<br><br>

<strong>Role Assigned:</strong> $role<br>
<strong>Assigned By:</strong> $apptName<br><br>

This role gives you access to features and responsibilities associated with your position. Please log in to your dashboard to explore your new permissions.<br><br>

If you believe this role was assigned in error or you need clarification, kindly contact the administrator.<br><br>

Congratulations, and thank you for being part of our school! <br><br>

<i>Best regards,<br>
$staff_cat,<br>
$site</i>
";
 
 
  $msg =[
      "name" => $staffName,
      "email" => $email,
      "subject" => $subject,
      "body" => $body,
      "attach" => null,
      ];
  
 $insert = inser_into_queue($msg);
  
   $_SESSION["success_msg"] ="Appointment successful ✓";  
  
    header("Location:$location");
    die();  
     
 }
 
 else{
     
   $_SESSION["error_msg"] ="Unable to appoint staff due to sql errors, Please try again.";  
    header("Location:$location");
    die();     
     
     }     
      
   }
  } 
  else{
      
   $_SESSION["error_msg"] ="Sorry you are not authorized to perform this request";  
    header("Location:$location");
    die();   
      
  }
 }
 
 elseif(isset($_POST["submit-add-staff"])){
 
 $surname =  ucwords(strtolower(trim($_POST["surname"])));
 $othernames =  ucwords(strtolower(trim($_POST["othernames"])));
$email =  strtolower(trim($_POST["email"]));
$num = trim($_POST["num"]);
$gender = trim($_POST["gender"]);
$title = trim($_POST["title"]);
$qualify = trim($_POST["qualify"]);

$profile = $_FILES["profile"];
$signature = $_FILES["signature"];
$btnValue =  $_POST["submit-add-staff"];

 
  $_SESSION["sumbit-attempt"] = true;
  $_SESSION["surname"]  = $surname;
  $_SESSION["othernames"] = $othernames;
  $_SESSION["email"] = $email;
  $_SESSION["number"] = $num;
  $_SESSION["qualify"] = $qualify;
  $_SESSION["parent_name"] = "";
  $_SESSION["parent_email"] = "";
  $_SESSION["parent_number"] ="";
  $_SESSION["resident"] = "";
  $_SESSION["state_origin"] = "";
  $_SESSION["lga_origin"] = "";
  $_SESSION["current_class"] = "";
  

if(!$surname){
  
  $_SESSION["autofocus"] = "surname";
  $_SESSION["error_msg"] = "*Surname is required";
 header("Location:$location");
   die();   
     
 }
 elseif(!$othernames){
  
  $_SESSION["autofocus"] = "othernames";   
 $_SESSION["error_msg"] = "*Othername(s) is required";
 header("Location: $location");
   die();   
     
 }
 
 elseif(!$email){
  $_SESSION["autofocus"] = "email";  
  $_SESSION["error_msg"]  = "*Staff's Email is required (preferably Gmail)";
 header("Location: $location");
   die();    
    
 }
 
 elseif(!validate_user_email($email)){
     
   $_SESSION["autofocus"] = "email";  
  $_SESSION["error_msg"]  = "*Please enter a valid email address (preferably Gmail)";
  $_SESSION["email"] = "";
 header("Location: $location");
   die();    
     
 }
 
 elseif(!$num){
  $_SESSION["autofocus"] = "number";  
  $_SESSION["error_msg"]  = "*Staff's phone number is required (preferably WhatsApp number)";
 header("Location: $location");
   die();    
    
 }
 
 elseif(!validate_phone_number($num)){
     
   $_SESSION["autofocus"] = "number";  
  $_SESSION["error_msg"]  = "*Please enter a valid phone number";
  $_SESSION["number"] = "";
 header("Location: $location");
   die();    
     
 }
 else{
 
 if($btnValue == "submit-staff-det"){
  
   if(check_exist($conn,"staffs","email",$email,"s")){
 //prevent duplicate entry for emails   

   $_SESSION["autofocus"] = "email";  
  $_SESSION["error_msg"]  = "*Email already in use";
  $_SESSION["email"] = "";
 header("Location: $location");
   die();

}

elseif(check_exist($conn,"staffs","number",$num,"s")){
 //prevent duplicate entry for number   

   $_SESSION["autofocus"] = "number";  
  $_SESSION["error_msg"]  = "*Phone number already in use";
  $_SESSION["number"] = "";
 header("Location: $location");
   die();

}   
     
 else{
   
 $Id = generate_id(8);
 $limit = 1000;
 while($limit && check_exist_id($Id)){
  //ensures a uniq staff id    
  $Id = generate_id(8);
  $limit--;
     
 }

if(!$limit){
 //Unable to generate uniq staff Id    
 $Id = substr(time(),2,8);  
    
}


 $cat = "Teacher";//default staff_cat
 $login_psw = generate_psw();
 $psw_hash = password_hash($login_psw,PASSWORD_DEFAULT);
 $status = "Active";//
 $status_reason = "Auto Verification";
 
 $insertData = [
     "conn" =>$conn,
     "table" => "staffs",
     "cols" => ['staff_id','staff_cat','title','surname','othernames','email','number','gender','status','status_reason','login_psw','timestamp','qualifications'],
     "vals" => [$Id,$cat,$title,$surname,$othernames,$email,$num,$gender,$status,$status_reason,$psw_hash,$DayDateTime,$qualify],
     "params" => "issssssssssss"
     
     ];
 
 $insert = insert_user_data($insertData);
  
  if($insert["status"] == "success"){
      
//upload staff profile & signature
if($profile["name"]){
 $targetFolder ="/images/staff/";
 $filename = upload_image_as_webp($profile, $targetFolder, "profile_", $Id);

if($filename && $filename !== "extension_error"){
   //file was uploaded
   update_user_data($conn,"staffs","profile","staff_id",$filename,$Id,"si");
   
 }
 else{

 $_SESSION["error_msg"] = "profile not uploaded: file as type not allowed"; 
     
 }
}

//upload staff signature
if($signature["name"]){
 
 $signatureRename = "";
 $signatureName = $signature["name"];
 $tempDir = $signature["tmp_name"];
 $signatureExt = strtolower(pathinfo($signatureName,PATHINFO_EXTENSION));
   
$allowedExt = ['png','jpg','jpeg','webp'];
 
 if(in_array($signatureExt,$allowedExt)){
 
  $rename = $Id.substr(time(),6,4);    
  $signatureRename = 'signature_'.$rename.'.'.$signatureExt;
  $signaturePath = $_SERVER["DOCUMENT_ROOT"].'/images/staff/'.$signatureRename;
     
  if(move_uploaded_file($tempDir,$signaturePath)){
   //signature uploaded to server successfully, update database   
  
 update_user_data($conn,"staffs","signature","staff_id",$signatureRename,$Id,"si");
  }
  
  else{
   
  if(isset($_SESSION["error_msg"])){
      
    $_SESSION["error_msg"].= "<br><br> signature not uploaded: Internal server error.";     
    
  } 
  else{
  
   $_SESSION["error_msg"] = "signature not uploaded: Internal server error.";       
  }    
     
  }
 }
 else{
 
   if(isset($_SESSION["error_msg"])){
      
  $_SESSION["error_msg"].= "<br><br> signature not uploaded: upload of $signatureExt file as signature is not allowed";       
    
  } 
  else{
  
  $_SESSION["error_msg"] = "signature not uploaded: upload of $signatureExt file as signature is not allowed";         
  }
 
  }  
 }  


 $subject = "Staff Portal Access Information";
$staff_name = $title." ".$surname." ".$othernames;

$body = "Dear $staff_name,<br><br>
You have been successfully added as a staff member on the school result portal by the administrator.<br><br>
Your login details are as follows:<br>
Email: $email<br>
Password: $login_psw<br><br>
Please log in using the link below:<br>
$rurl<br>
For security reasons, we strongly recommend that you change your password immediately after your first login.
<br><br>
If you experience any issues accessing your account, kindly contact the ICT-Director for assistance.<br><br>
We are glad to have you on board and wish you a productive experience using the platform.<br><br>
<i>Best regards,<br>
$staff_cat,<br>
$site</i>";
  
 
   $msg =[
      "name" => $staff_name,
      "email" => $email,
      "subject" => $subject,
      "body" => $body,
      "attach" => null,
      ];
  
 $insert = inser_into_queue($msg);
  
 $HisHer = switch_gender($gender,"possessive_adj"); 
  $_SESSION["success_msg"] ="$staff_name was added successfully ✓<br><br>
  $HisHer login details are as follows:<br>
    Email: $email<br>
    Password: $login_psw<br><br>";  
  
   unset($_SESSION["sumbit-attempt"]);
   
    header("Location:$location");
    die();
 
  }
  else{
      
     $_SESSION["autofocus"] = "";  
  $_SESSION["error_msg"]  = "*failed to add staff's details, please try again";
 header("Location: $location");
   die();     
      
   }
  }
 } 
 elseif($btnValue == "edit-staff-det"){

 $Id =  trim(htmlspecialchars($_POST["hidden_id"],ENT_QUOTES,'UTF-8'));
 
if($Id){
    
 $staff_det = collect_user_data($conn,"staffs","staff_id",$Id,"i");

 $old_title = $staff_det["title"];
$old_qualify=$staff_det["qualifications"];
 $old_surname = $staff_det["surname"];
 $old_othernames=$staff_det["othernames"];
 $old_email =$staff_det["email"];
 $old_num = $staff_det["number"];
 $old_gender = $staff_det["gender"];
 $old_profile = $staff_det["profile"];
 $old_signature = $staff_det["signature"];
 
 
  $_SESSION["success_msg"] ="";
  $_SESSION["success_error"] ="";
  $upd = 0; $err =0;
  if($title && $title != $old_title){
  if(update_user_data($conn,"staffs","title","staff_id",$title,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Staff's title updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update staff's title: Database error"; 
    $err++;  
   }
  }
 
   if($qualify && $qualify != $old_qualify){
  if(update_user_data($conn,"staffs","qualifications","staff_id",$qualify,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Staff's Qualification(s) updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update staff's Qualification: Database error"; 
    $err++;  
   }
  }
 
    
 if($surname && $surname != $old_surname){
  if(update_user_data($conn,"staffs","surname","staff_id",$surname,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Staff's surname updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update staff's surname: Database error"; 
    $err++;  
   }
  }
 
 
 if($othernames && $othernames != $old_othernames){
  if(update_user_data($conn,"staffs","othernames","staff_id",$othernames,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Staff's othername(s) updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update staff's othername(s): Database error"; 
    $err++;  
   }
  }
 
 
if($email && $email != $old_email){
  if(update_user_data($conn,"staffs","email","staff_id",$email,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Staff's email updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update staff's email: Database error"; 
    $err++;  
   }
  }
  
 if($num && $num != $old_num){
  if(update_user_data($conn,"staffs","number","staff_id",$num,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Staff's phone number updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update staff's number: Database error"; 
    $err++;  
   }
  } 
    
 
if($gender && $gender != $old_gender){
  if(update_user_data($conn,"staffs","gender","staff_id",$gender,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Staff's gender updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update staff's gender: Database error"; 
    $err++;  
   }
  }
 
 
//upload staff profile 
if($profile["name"]){
 $targetFolder ="/images/staff/";
 $filename = upload_image_as_webp($profile, $targetFolder, "profile_", $Id);

if($filename && $filename !== "extension_error"){
   //file was uploaded
   update_user_data($conn,"staffs","profile","staff_id",$filename,$Id,"si");
 
   // remove old prf from server 
if (!empty($old_profile)) {
    $old_profile = basename($old_profile);
    $oldprfDir = $_SERVER["DOCUMENT_ROOT"] . '/images/staff/' . $old_profile;

    if (is_file($oldprfDir)) {
        unlink($oldprfDir);
    }
}
   
      $upd++;
$_SESSION["success_msg"] .="<br>• Profile updated successfully ✓";

 }
 else{

 $_SESSION["error_msg"] = "profile not uploaded: file as type not allowed"; 
     
 }
}

//upload staff signature
if($signature["name"]){
 
 $signatureRename = "";
if (!empty($_POST['cleaned_signature'])) {
    $data = $_POST['cleaned_signature'];
    $data = str_replace('data:image/png;base64,', '', $data);
    $data = base64_decode($data);
    
    $prefix = $Id.rand(10,99);
    $signatureRename = 'signature_'.$prefix.'.png';
 file_put_contents($_SERVER["DOCUMENT_ROOT"].'/images/staff/'.$signatureRename, $data);
    
 update_user_data($conn,"staffs","signature","staff_id",$signatureRename,$Id,"si");   
   $upd++; 
   
   $_SESSION["success_msg"] .="<br>• signature updated successfully ✓";


} 
else{

 $signatureName = $signature["name"];
 $tempDir = $signature["tmp_name"];
 $signatureExt = strtolower(pathinfo($signatureName,PATHINFO_EXTENSION));
   
$allowedExt = ['png','jpg','jpeg','webp'];
 
 if(in_array($signatureExt,$allowedExt)){
 
  $rename = $Id.substr(time(),6,4);    
  $signatureRename = 'signature_'.$rename.'.'.$signatureExt;
  $signaturePath = $_SERVER["DOCUMENT_ROOT"].'/images/staff/'.$signatureRename;
     
  if(move_uploaded_file($tempDir,$signaturePath)){
   //signature uploaded to server successfully, update database   
  
 update_user_data($conn,"staffs","signature","staff_id",$signatureRename,$Id,"si");
 $upd++;
  $_SESSION["success_msg"] .="<br>• signature updated successfully ✓";

  }
  
  else{
   
  if(isset($_SESSION["error_msg"])){
      
    $_SESSION["error_msg"].= "<br><br> signature not uploaded: Internal server error.";     
    
  } 
  else{
  
   $_SESSION["error_msg"] = "signature not uploaded: Internal server error.";       
  }    
     
  }
 }
 else{
 
   if(isset($_SESSION["error_msg"])){
      
  $_SESSION["error_msg"].= "<br><br> signature not uploaded: upload of $signatureExt file as signature is not allowed";       
    
  } 
  else{
  
  $_SESSION["error_msg"] = "signature not uploaded: upload of $signatureExt file as signature is not allowed";         
  }
 
 }  
 }  

}


 if(!$upd){
 
 unset($_SESSION["success_msg"]);
 
if(!$err){

 $_SESSION["error_msg"] ="You have not made any changes";
 $err++;    
    
   }
 }

 if(!$err){
     
 unset($_SESSION["error_msg"]);
    
 }
 
 //end of execution 
  $_SESSION["autofocus"] = ""; 
$string.="&msg_report=update completed&report=suc";

  unset($_SESSION["sumbit-attempt"]);
 header("Location:$string");
 die();
 
    
}
else{
  // if staff_if is not set at background (hidden_id)  
   
   $_SESSION["autofocus"] = "";  
  $_SESSION["error_msg"]  = "*Sorry, something went wrong, please logout, then login and try again.";
 header("Location: $location");
   die();     
    
}
     
 }
  else{
      
  $_SESSION["autofocus"] = "";  
  $_SESSION["error_msg"]  = "*unknown request";
 header("Location: $location");
   die();     
      
    }   
   }
 }
  
 elseif(isset($_POST["submit-add-students"])){
 
 $surname =  ucwords(strtolower(trim(htmlspecialchars($_POST["surname"],ENT_QUOTES,'UTF-8'))));
 $othernames =  ucwords(strtolower(trim(htmlspecialchars($_POST["othernames"],ENT_QUOTES,'UTF-8'))));

$pname =  ucwords(strtolower(trim(htmlspecialchars($_POST["pname"],ENT_QUOTES,'UTF-8'))));
$pemail =  strtolower(trim(htmlspecialchars($_POST["pemail"],ENT_QUOTES,'UTF-8')));
$pnum = trim(htmlspecialchars($_POST["pnum"],ENT_QUOTES,'UTF-8'));
$gender = trim(htmlspecialchars($_POST["gender"],ENT_QUOTES,'UTF-8'));
$currentClass = trim(htmlspecialchars($_POST["current_class"],ENT_QUOTES,'UTF-8'));

$date  = trim(htmlspecialchars($_POST["year"],ENT_QUOTES,'UTF-8'));
$lga = trim(htmlspecialchars($_POST["lga"],ENT_QUOTES,'UTF-8'));
$state = trim(htmlspecialchars($_POST["state"],ENT_QUOTES,'UTF-8'));
$resident = trim(htmlspecialchars($_POST["resident"],ENT_QUOTES,'UTF-8'));
$dob = $_POST["dob"];
$allowDuplicate = trim($_POST["allow-duplicate"]);


$profile = $_FILES["stdprofile"];
$btnValue = $_POST["submit-add-students"];

$year = null;
$formattedDOB = null;
if($date){
$timestamp = strtotime($date . "-01"); // add day to make it valid
$year = date("M, Y", $timestamp);
    
}

if($dob){

 // Create a DateTime object from the input string
$dateformat = DateTime::createFromFormat('Y-m-d', $dob);
// Format it to the desired output
$formattedDOB = $dateformat->format('d-m-Y');   
}


  $_SESSION["sumbit-attempt"] = true;
  $_SESSION["surname"]  = $surname;
  $_SESSION["othernames"] = $othernames;
  $_SESSION["email"] = "";
  $_SESSION["number"] = "";
  $_SESSION["parent_name"] = $pname;
  $_SESSION["parent_email"] = $pemail;
  $_SESSION["parent_number"] =$pnum;
  $_SESSION["resident"] =  $resident;
  $_SESSION["std_state"] = $state;
  $_SESSION["std_lga"] = $lga;
  $_SESSION["current_class"] = $currentClass;
   $_SESSION["dob"] = $dob;
$_SESSION["year_admitted"] = $date;


if(!$surname){
  
  $_SESSION["autofocus"] = "surname";
  $_SESSION["error_msg"] = "*Surname is required";
 header("Location:$location");
   die();   
     
 }
 elseif(!$othernames){
  
  $_SESSION["autofocus"] = "othernames";   
 $_SESSION["error_msg"] = "*Othername(s) is required";
 header("Location: $location");
   die();   
     
 }
 
 elseif($pemail && !validate_user_email($pemail)){
     
   $_SESSION["autofocus"] = "email";  
  $_SESSION["error_msg"]  = "*Please enter a valid email address (preferably Gmail)";
  $_SESSION["email"] = "";
 header("Location: $location");
   die();    
     
 }
 
 elseif($pnum && !validate_phone_number($pnum)){
     
   $_SESSION["autofocus"] = "number";  
  $_SESSION["error_msg"]  = "*Please enter a valid phone number";
  $_SESSION["number"] = "";
 header("Location: $location");
   die();    
     
 }
 else{
 
 if($btnValue == "submit-student-det"){
  
 //check duplicates
 $std_name = $surname . " " . $othernames;

 if(check_exist3($conn,"students","surname","othernames","current_class",$surname,$othernames,$currentClass,"sss") && !$allowDuplicate){

$heShe = switch_gender($gender,"pronoun"); 
 $_SESSION["error_msg"] = "$std_name already exist in $currentClass. If $heShe is another student in the same class, Please mark the checkbox 'Allow Duplicate Names' before proceeding";
   
    $_SESSION["autofocus"] = "surname";  
 
    header("Location: $location");
   die();    
     
 }
  
 
 $Id = generate_id(8);
 $limit = 1000;
 while($limit && check_exist_id($Id)){
  //ensures a uniq student id    
  $Id = generate_id(8);
  $limit--;
 }

if(!$limit){
 //Unable to generate uniq student Id    
 $Id = substr(time(),2,8);
}


 $pin =  generatePin(8);
 $limit = 1000;
 while($limit && check_exist($conn,"students","std_pin",$pin,"s")){
  //ensures a uniq student pin   
 $pin =  generatePin(8); //8 chars
 $limit--;
     
 }

if(!$limit){
 //Unable to generate uniq student pin    
$pin=strtoupper(bin2hex(random_bytes(5))); // 10 chars
    
}
 
 
 $status = "Active";//
 $status_reason = "Auto Verification";
 
 $insertData = [
     "conn" =>$conn,
     "table" => "students",
     "cols" => ['std_id','surname','othernames','current_class','year_admitted','std_state','std_lga','birth_date','resident','parent_name','parent_email','parent_number','gender','status','status_reason','std_pin','timestamp'],
     "vals" => [$Id,$surname,$othernames,$currentClass,$year,$state,$lga,$formattedDOB,$resident,$pname,$pemail,$pnum,$gender,$status,$status_reason,$pin,$DayDateTime],
     "params" => "issssssssssssssss"
     
     ];
 
 $insert = insert_user_data($insertData);
  
  if($insert["status"] == "success"){
      
//upload student profile 
if($profile["name"]){
 
$targetFolder =create_profile_path();
 $filename = upload_image_as_webp($profile, $targetFolder, "profile_", $Id);

if($filename && $filename !== "extension_error"){
   //file was uploaded
   update_user_data($conn,"students","profile","std_id",$filename,$Id,"si");
   
 }
 else{

 $_SESSION["error_msg"] = "profile not uploaded: file type not allowed"; 
     
 }
}


 if($pemail){
     
 $subject = "Access Details for Your Ward's Result Portal";
$body = "Dear $pname,<br><br>
We are pleased to inform you that your ward, <strong>$std_name</strong>, has been successfully registered on the school's result portal.<br><br>
You can now access your ward's academic results using the details below:<br><br>
<strong>Result Checking PIN:</strong> $pin<br>
<strong>Portal Link:</strong> <a href='$rurl'>$rurl</a><br><br>

Please keep this information secure and do not share it with unauthorized persons.<br><br>
If you experience any difficulty accessing your ward’s result, kindly contact the ICT Director of the school for assistance.<br><br>
We appreciate your continued support and wish <strong>$std_name</strong> excellent academic success.<br><br>
<i>Best regards,<br>
$site</i>";
 
   $msg =[
      "name" => $pname,
      "email" => $pemail,
      "subject" => $subject,
      "body" => $body,
      "attach" => null,
      ];
      
 $insert = inser_into_queue($msg);
 }
  
 $_SESSION["success_msg"] ="$std_name was added successfully ✓";  
  
   unset($_SESSION["sumbit-attempt"]);
   
    header("Location:$location");
    die();
 
  }
  else{
      
     $_SESSION["autofocus"] = "";  
  $_SESSION["error_msg"]  = "*failed to add student's details, please try again";
 header("Location: $location");
   die();     
      
   }
  
 } 
 elseif($btnValue == "edit-student-det"){

 $Id =  trim(htmlspecialchars($_POST["hidden_id"],ENT_QUOTES,'UTF-8'));
 
if($Id){
    
 $student_det = collect_user_data($conn,"students","std_id",$Id,"i");

 $old_surname = $student_det["surname"];
 $old_othernames =$student_det["othernames"];
 $old_stdname = $old_surname." ".$old_othernames;
 $old_pname =$student_det["parent_name"];
 $old_pemail=$student_det["parent_email"];
 $old_pnum =$student_det["parent_number"];
 $old_gender = $student_det["gender"];
 $old_profile = $student_det["profile"];
 $old_state = $student_det["std_state"];
 $old_lga = $student_det["std_lga"];
 $old_dob = $student_det["birth_date"];
 $old_resident = $student_det["resident"];
 $old_year =$student_det["year_admitted"];
 $old_class=$student_det["current_class"];
 $pin =$student_det["std_pin"];
 
 
  $_SESSION["success_msg"] ="";
  $_SESSION["success_error"] ="";
  $upd = 0; $err =0;
  if($year && $year != $old_year){
  if(update_user_data($conn,"students","year_admitted","std_id",$year,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Student's year of admission updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update student's year of admission: Database error"; 
    $err++;  
   }
  }
  
   if($currentClass && $currentClass != $old_class){
  if(update_user_data($conn,"students","current_class","std_id",$currentClass,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Student's current class updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update student's current class: Database error"; 
    $err++;  
   }
  } 
    
 if($surname && $surname != $old_surname){
  if(update_user_data($conn,"students","surname","std_id",$surname,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Student's surname updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update student's surname: Database error"; 
    $err++;  
   }
  }
 
 
 if($othernames && $othernames != $old_othernames){
  if(update_user_data($conn,"students","othernames","std_id",$othernames,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Student's othername(s) updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update student's othername(s): Database error"; 
    $err++;  
   }
  }
 
 
if($pemail && $pemail != $old_pemail){
  if(update_user_data($conn,"students","parent_email","std_id",$pemail,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Parent's email updated successfully ✓";
      
   $upd++;
 
 //resend email to newly editted email  
 $pname = null_check($pname,$old_pname);
 $stdname = $surname." ".$othernames;
 $std_name = null_check($stdname,$old_stdname);
 
 $subject = "Access Details for Your Ward's Result Portal";
$body = "Dear $pname,<br><br>
We are pleased to inform you that your ward, <strong>$std_name</strong>, has been successfully registered on the school's result portal.<br><br>
You can now access your ward's academic results using the details below:<br><br>
<strong>Result Checking PIN:</strong> $pin<br>
<strong>Portal Link:</strong> <a href='$rurl'>$rurl</a><br><br>

Please keep this information secure and do not share it with unauthorized persons.<br><br>
If you experience any difficulty accessing your ward’s result, kindly contact the ICT Director of the school for assistance.<br><br>
We appreciate your continued support and wish <strong>$std_name</strong> excellent academic success.<br><br>
<i>Best regards,<br>
$site</i>";
 
   $msg =[
      "name" => $pname,
      "email" => $pemail,
      "subject" => $subject,
      "body" => $body,
      "attach" => null,
      ];
      
 $insert = inser_into_queue($msg);

 }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update parent's email: Database error"; 
    $err++;  
   }
  }
  
  if($pname && $pname != $old_pname){
  if(update_user_data($conn,"students","parent_name","std_id",$pname,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Parent's name updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update parent's name: Database error"; 
    $err++;  
   }
  }
  

 if($pnum && $pnum != $old_pnum){
  if(update_user_data($conn,"students","parent_number","std_id",$pnum,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Parent's phone number updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update parent's number: Database error"; 
    $err++;  
   }
  } 
    
 
if($gender && $gender != $old_gender){
  if(update_user_data($conn,"students","gender","std_id",$gender,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Student's gender updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update student's gender: Database error"; 
    $err++;  
   }
  }
 
 if($state && $state != $old_state){
  if(update_user_data($conn,"students","std_state","std_id",$state,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Student's State of origin updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update student's state of origin: Database error"; 
    $err++;  
   }
  }
 
 if($lga && $lga != $old_lga){
  if(update_user_data($conn,"students","std_lga","std_id",$lga,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Student's LGA updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update student's LGA: Database error"; 
    $err++;  
   }
  }

 if($formattedDOB && $formattedDOB != $old_dob){
  if(update_user_data($conn,"students","birth_date","std_id",$formattedDOB,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Student's Date of birth updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update student's LGA: Database error"; 
    $err++;  
   }
  }

 
  if($resident && $resident != $old_resident){
  if(update_user_data($conn,"students","resident","std_id",$resident,$Id,"si")){
  $_SESSION["success_msg"].="<br>• Student's residential address updated successfully ✓";
      
   $upd++;   
  }
  else{
      
 $_SESSION["error_msg"].="<br>• Failed to update student's residential address: Database error"; 
    $err++;  
   }
  }
 
 
 
//upload students profile 
if($profile["name"]){
$targetFolder = create_profile_path();
 $filename = upload_image_as_webp($profile, $targetFolder, "profile_", $Id);

if($filename && $filename !== "extension_error"){
   //file was uploaded
   update_user_data($conn,"students","profile","std_id",$filename,$Id,"si");
 
  
   // do not remove old prf from server for now so  that old results can use old uniform i.e Grade 5 -> Jss1
   /*  
if (!empty($old_profile)) {
    $old_profile = basename($old_profile);
    $oldprfDir = $_SERVER["DOCUMENT_ROOT"] . '/images/students/' . $old_profile;

    if (is_file($oldprfDir)) {
        unlink($oldprfDir);
    }
}
   */
   
      $upd++;
$_SESSION["success_msg"] .="<br>• Profile updated successfully ✓";

 }
 else{

 $_SESSION["error_msg"] = "profile not updated: file as type not allowed"; 
     
 }
}


 if(!$upd){
 
 unset($_SESSION["success_msg"]);
 
if(!$err){

 $_SESSION["error_msg"] ="You have not made any changes";
 $err++;    
    
   }
 }

 if(!$err){
     
 unset($_SESSION["error_msg"]);
    
 }
 
 //end of execution 
  $_SESSION["autofocus"] = ""; 
$string.="&msg_report=update completed&report=suc";

  unset($_SESSION["sumbit-attempt"]);
 header("Location:$string");
 die();
    
}
else{
  // if std_id is not set at background (hidden_id)  
   
   $_SESSION["autofocus"] = "";  
  $_SESSION["error_msg"]  = "*Sorry, something went wrong, please logout, then login and try again.";
 header("Location: $location");
   die();     
    
}
     
 }
  else{
      
  $_SESSION["autofocus"] = "";  
  $_SESSION["error_msg"]  = "*unknown request";
 header("Location: $location");
   die();     
      
    }   
   }
 }
  
 elseif(isset($_POST["submit-assign-cteach"])){
  
  if(in_array($staff_cat,$appointers)){
  
   $staff =  trim(htmlspecialchars($_POST["staff"],ENT_QUOTES,'UTF-8'));  
   $class =  trim(htmlspecialchars($_POST["class"],ENT_QUOTES,'UTF-8'));   

  if(!$staff || !$class){
       
   $_SESSION["error_msg"] ="Empty data input";  
    header("Location:$location");
    die();    
      
  }
  
elseif(!check_exist($conn,"staffs","staff_id",$staff,"i")){
 
   $_SESSION["error_msg"] ="Invalid Staff";  
    header("Location:$location");
    die();    
    
}

 elseif(check_exist2($conn,"staffs","staff_id","staff_cat",$staff,$dirgen,"is")){
 
   $_SESSION["error_msg"] ="Cannot assign class to the selected staff";  
    header("Location:$location");
    die();    
    
}

 elseif(check_exist($conn,"staffs","class_handling",$class,"s")){

 $staff_det = collect_user_data($conn,"staffs","class_handling",$class,"s");

$staffName = $staff_det["title"]." ".$staff_det["surname"]." ".$staff_det["othernames"];
$Id = $staff_det["staff_id"];

 if($Id == $staff){
    
   $_SESSION["error_msg"] ="$class had already been assigned to $staffName.";  
    header("Location:$location");
    die(); 
     
 } 
 
 $_SESSION["re-assign"] =true;
 $_SESSION["staff"] = $staff;
 $_SESSION["class"] = $class;
 $_SESSION["prev_handler"] = $Id;

   $_SESSION["success_msg"] =''.$class.' had already been assigned to '.$staffName.', do you want to re-assign it? <br>
   <a href="/add_new?re-assign-class" id="re-assign-role">Yes, Re-assign '.$class.'</a>';  
    header("Location:$location");
    die();    
    
}

 else{
      
 //all conditions satisfied 
 
 if(update_user_data($conn,"staffs","class_handling","staff_id",$class,$staff,"si")){
     
//notify staff  
$appt_det = collect_user_data($conn,"staffs","staff_id",$staff_id,"i");
$apptName = $appt_det["title"]." ".$appt_det["surname"]." ".$appt_det["othernames"];


$staff_det = collect_user_data($conn,"staffs","staff_id",$staff,"i");
$staffName = $staff_det["title"]." ".$staff_det["surname"]." ".$staff_det["othernames"];
 $email = $staff_det["email"];
 $site = ucwords(strtolower($site));
 $subject = "New Class Assignment";
$body = "

We’re pleased to inform you that you have been assigned to a new class on <strong>$site</strong> Result Platform.<br><br>

 <strong>Class Assigned:</strong> $class<br>
<strong>Assigned By:</strong> $apptName<br><br>

This class assignment gives you access to features and responsibilities associated with result uploads and compilations for the assigned class. Please log in to your dashboard to explore your new permissions.<br><br>

If you believe this class was assigned in error or you need clarification, kindly contact the administrator.<br><br>

Congratulations, and thank you for being part of our school! <br><br>

<i>Best regards,<br>
$staff_cat,<br>
$site</i>
";
 
 
  $msg =[
      "name" => $staffName,
      "email" => $email,
      "subject" => $subject,
      "body" => $body,
      "attach" => null,
      ];
  
 $insert = inser_into_queue($msg);
  
   $_SESSION["success_msg"] ="Class assigned successfully ✓";  
  
    header("Location:$location");
    die();  
     
 }
 
 else{
     
   $_SESSION["error_msg"] ="Unable to assign class due to sql errors, Please try again.";  
    header("Location:$location");
    die();     
     
     }     
      
   }
  } 
  else{
      
   $_SESSION["error_msg"] ="Sorry you are not authorized to perform this request";  
    header("Location:$location");
    die();   
      
  }
 }

elseif(isset($_POST["submit_add_stds_photo"])){


$std_class = $_POST["std_class"];
$Id = trim($_POST["stds"]);
$profile = $_FILES["stdprofile"];
  
$_SESSION["std_class"] = $std_class;
  
if(!$Id){
      
  $_SESSION["error_msg"] ="Sorry something went wrong, Please refresh the page and try again.";  
    header("Location:$location");
    die();    
    
} 
  
//upload student profile 
if($profile["name"]){
 $targetFolder = create_profile_path();
 $filename = upload_image_as_webp($profile, $targetFolder, "profile_", $Id);

if($filename && $filename !== "extension_error"){
   //file was uploaded
   update_user_data($conn,"students","profile","std_id",$filename,$Id,"si");
  
   $std = get_user_name($Id);
 $std_name = $std["fullname"];
$_SESSION["success_msg"] ="$std_name's photo uploaded successfully ✓";
  
 }
 else{

 $_SESSION["error_msg"] = "profile not uploaded: file as type not allowed"; 
     
 }
}  
else{

 $_SESSION["error_msg"] = "Please select a photo to upload";      
    
} 


  header("Location:$location");
    die();
    
}
 
elseif(isset($_POST["submit-staff-signature"])){
  $signature = trim($_POST["signature"]); 
  $folderName = trim($_POST["folder"]); 
  $staff = trim($_POST["staff"]);  
 
  $folderPath = $_SERVER["DOCUMENT_ROOT"]."/background-remover/uploads/".$folderName;
 $targetSignature = $folderPath."/".$signature;
 $targetSignaturePath = $_SERVER["DOCUMENT_ROOT"]."/images/staff";
 
 //copy signature to $targetSignaturePath
 
 $copySignature = copy_processed_signature($targetSignature, $targetSignaturePath);


 if($copySignature){

  $staffdet = collect_user_data($conn,"staffs","staff_id",$staff,"i");
  $staffname = $staffdet["title"]." ".$staffdet["othernames"];
  $oldSignature = $staffdet["signature"];
  
   //update db    
  update_user_data($conn, "staffs","signature", "staff_id",$signature,$staff,"si");
 
 if($oldSignature !== $signature){
  $oldSignaturePath = $_SERVER["DOCUMENT_ROOT"].'/images/staff/'.$oldSignature;
   if(is_file($oldSignaturePath)){
      unlink($oldSignaturePath);
   } 
 }
 
  $msg = "$staffname's signature was set successfully";
 header("Location:/background-remover/view?folder=".$folderName."&msg_report=".urlencode($msg)."&report=success");
 die();
     
 }
 else{
    
  $msg = "Unable to set signature, please try again.";
 header("Location:/background-remover/view?folder=".$folderName."&msg_report=".urlencode($msg)."&report=failed");
 die();   
 }
}

elseif(isset($_POST["submit-add-grades"])){
    
$score_range =trim($_POST["score_range"]);
$grade_suffix = strtoupper(trim($_POST["grade_suffix"]));
$grade_nonsuffix = strtoupper(trim($_POST["grade_nonsuffix"]));
$remark = ucwords(strtolower(trim($_POST["remark"])));
$btnValue = strtolower(trim($_POST["submit-add-grades"]));
 
 $_SESSION["submit-attempt"]=true;
 $_SESSION["score_range"] = $score_range;
 $_SESSION["grade_suffix"]= $grade_suffix;
 $_SESSION["grade_nonsuffix"]=$grade_nonsuffix;
 $_SESSION["remark"] =$remark;
 
 
$grade_suffix = preg_replace('/\s+/', '', trim($grade_suffix));
$validGrade = '/^[A-Za-z][0-9]+$/';
 
// Remove extra spaces around the dash
$score_range = preg_replace('/\s*-\s*/', ' - ', trim($score_range));
$validRange = '/^\d+\s-\s\d+$/';


// Split into lower and upper limits
[$lowerRange, $upperRange] = array_map('intval', explode(' - ', $score_range));


if (!preg_match($validRange, $score_range)) {
  $_SESSION["score_range"]="";
    $_SESSION["error_msg"] = "Please enter a valid score range.";
    header("Location:$location");
    die();

}

elseif ($lowerRange >= $upperRange) {
   $_SESSION["score_range"] ="";
    $_SESSION["error_msg"] = "The lower score must be less than the upper score.";
    header("Location:$location");
    die();

}
 elseif(!$grade_suffix || !$grade_nonsuffix || !$remark){
     
  $_SESSION["error_msg"] ="*All fields are required";  
    header("Location:$location");
    die();    
     
 }
 elseif(is_numeric($remark) || str_word_count($remark >3)){
   $_SESSION["remark"]="";  
  $_SESSION["error_msg"] ="Please enter a valid remark e.g Credit, Good, Very Good or Excellent";  
    header("Location:$location");
    die();  
     
 }
 elseif(is_numeric($grade_nonsuffix) || strlen($grade_nonsuffix) >1){
     $_SESSION["grade_nonsuffix"]="";
    $_SESSION["error_msg"] ="Please enter a valid grade with no suffix e.g A, B, C, D, E or F";  
    header("Location:$location");
    die();    
     
 }
   
elseif (!preg_match($validGrade, $grade_suffix)) {
$_SESSION["grade_suffix"]="";
    $_SESSION["error_msg"] = "Please enter a valid grade with suffix e.g. A1, B2, B3, C4, etc.";
    header("Location:$location");
    die();

}
 else{
 //good to go
 
 if($btnValue == "submit-grade-details"){
     
 if(check_exist($conn,"grading_system","score_range",$score_range,"s")){
     
   $_SESSION["score_range"]="";
   $_SESSION["error_msg"] = "The entered range already exist, please enter another range";
    header("Location:$location");
    die();  
     
 }  
    
    $insertData =[
     "conn" => $conn,
     "table"=> "grading_system",
     "cols"=> ['score_range','grade_suffix','grade_nonsuffix','remark','lower_limit','upper_limit'],
     "vals"=> [$score_range,$grade_suffix,$grade_nonsuffix,$remark,$lowerRange,$upperRange],
     "params"=> "ssssii"
     
     ];
    
 $insert = insert_user_data($insertData);
 if($insert["status"]=="success"){
  
  if(isset($_SESSION["submit-attempt"])){
  unset($_SESSION["submit-attempt"]);  
  }
  
$msg_report = http_build_query([
    'msg_report' => 'Grade saved successfully',
    'report' => 'success'
]);

if (strpos($location, '?') === false) {
    $location .= '?' . $msg_report;
} else {
    $location .= '&' . $msg_report;
}

header("Location: $location");
die();
     
 }
  else{
      
  $_SESSION["error_msg"] ="Sorry,something went wrong while prossesing your request, please try again.";  
    header("Location:$location");
    die();     
  }   
 }
 elseif($btnValue == "edit-grade-details"){
  $grade_id = trim($_POST["grade_id"]);
  $location = $_SERVER["HTTP_REFERER"];
  if(!$grade_id){
      
 $_SESSION["error_msg"] ="Sorry,something went wrong while prossesing your request, please reload the page and try again.";  
    header("Location:$location");
    die();  
      
  }
  else{
   
 $grade_det = collect_user_data($conn,"grading_system","id",$grade_id,"i");

$old_score_range  = $grade_det["score_range"];
$old_grade_suffix = $grade_det["grade_suffix"];
$old_grade_nonsuffix = $grade_det["grade_nonsuffix"];
$old_remark = $grade_det["remark"];
$old_lowerRange = $grade_det["lower_limit"];
$old_upperRange = $grade_det["upper_limit"];
    
   
  $upd=0;
  $_SESSION["success_msg"] = "";
  if($score_range && $score_range != $old_score_range){
  if(update_user_data($conn,"grading_system","score_range","id",$score_range,$grade_id,"si")) {
   $upd++;   
   $_SESSION["success_msg"].="<br>Score Range updated successfully"; 
    }  
  }
  
   if($lowerRange && $lowerRange != $old_lowerRange){
  if(update_user_data($conn,"grading_system","lower_limit","id",$lowerRange,$grade_id,"si")) {
   $upd++;   
   $_SESSION["success_msg"].="<br>Score Range updated successfully"; 
    }  
  } 
  
     if($upperRange && $upperRange != $old_upperRange){
  if(update_user_data($conn,"grading_system","upper_limit","id",$upperRange,$grade_id,"si")) {
   $upd++;   
   $_SESSION["success_msg"].="<br>Score Range updated successfully"; 
    }  
  }
  
   if($grade_suffix && $grade_suffix != $old_grade_suffix){
  if(update_user_data($conn,"grading_system","grade_suffix","id",$grade_suffix,$grade_id,"si")) {
   $upd++;   
   $_SESSION["success_msg"].="<br>Grade with suffix updated successfully"; 
    }  
  }
  
   if($grade_nonsuffix && $grade_nonsuffix != $old_grade_nonsuffix){
  if(update_user_data($conn,"grading_system","grade_nonsuffix","id",$grade_nonsuffix,$grade_id,"si")) {
   $upd++;   
   $_SESSION["success_msg"].="<br>Grade without suffix updated successfully"; 
    }  
  }
  
  if($remark && $remark != $old_remark){
  if(update_user_data($conn,"grading_system","remark","id",$remark,$grade_id,"si")) {
   $upd++;   
   $_SESSION["success_msg"].="<br>Grade remark updated successfully"; 
    }  
  }
  
 if(!$upd){
  
  $_SESSION["success_msg"] = "No changes was made";   
 }
  
 $msg_report = http_build_query([
    'msg_report' => 'Update completed successfully',
    'report' => 'success'
]);

$location = "/grading_system";
if (strpos($location, '?') === false) {
    $location .= '?' . $msg_report;
} else {
    $location .= '&' . $msg_report;
}

  if(isset($_SESSION["submit-attempt"])){
  unset($_SESSION["submit-attempt"]);  
  }

header("Location: $location");
die(); 
  
  }
 }
 else{
  
    $_SESSION["error_msg"] ="unknown request";  
    header("Location:$location");
    die();    
           
  }
 }
}

elseif(isset($_POST["submit-staff-replacement"])){
    
  $staff = trim($_POST["staff"]);
  $replacement  = trim($_POST["replacement"]);
 $requesterCat = $_SESSION["staff_cat"];
 
 
 if($staff == $replacement){
   
     $_SESSION["error_msg"] ="Error: You selected the same staff";  
    header("Location:$location");
    die();   
     
 }
 
 if(!in_array($requesterCat, $appointers)){
   
  $_SESSION["error_msg"] ="Error: You are not authorized to perform the requested action";  
    header("Location:$location");
    die();  
     
 }
 

$staffdet = collect_user_data($conn,'staffs','staff_id',$staff,'s');
$staffCat = $staffdet["staff_cat"];
$staffClass = $staffdet["class_handling"];
$staffname = $staffdet["title"]." ".$staffdet["surname"]." ".$staffdet["othernames"];

if($staffCat == $dirgen){

  $_SESSION["error_msg"] ="The selected staff cannot be replaced.";  
    header("Location:$location");
    die();   
    
}

//begin replacement in on staffs table
 update_user_data($conn,'staffs','class_handling','staff_id',$staffClass,$replacement,'si');
 update_user_data($conn,'staffs','staff_cat','staff_id',$staffCat,$replacement,'si');
  
  
 update_user_data($conn,'staffs','class_handling','staff_id',"",$staff,'si');
 update_user_data($conn,'staffs','staff_cat','staff_id',"Teacher",$staff,'si');
 
 // replace on result table for only the current term  
$current = get_current_session();
$currentSession = $current['session'];
$currentTerm = $current['term'];

$tables = [
    form_table_name("results_",$currentSession),
     form_table_name("subject_records_",$currentSession),
     'class_set'
    ];

foreach ($tables as $table){
    
  if($table == "class_set"){
   
 if(check_exist3($conn,$table,'staff_id','session','term',$staff,$currentSession,$currentTerm,'iss')){
  update_user_data3($conn,$table,'staff_id','staff_id','session','term',$replacement,$staff,$currentSession,$currentTerm,'iiss');
   }    
  }
  
  else{
  
  if(check_exist2($conn,$table,'staff_id','term',$staff,$currentTerm,'is')){
  update_user_data2($conn,$table,'staff_id','staff_id','term',$replacement,$staff,$currentTerm,'iis');
  }     
      
  }  
    
}


 $_SESSION["success_msg"] ="$staffname replaced successfully";  
    header("Location:$location");
    die(); 

}

  //you can add more btns here.
else{
     $_SESSION["error_msg"] ="unknown button name";  
    header("Location:$location");
    die();    
        
    }   
    
    
}  
 else{
 
   $_SESSION["error_msg"] ="*Unauthorized request !";  
    header("Location:$location");
    die();    
     
     
  }   
    
 }
}
else{
    $_SESSION["error_msg"] ="unknown request method";  
    header("Location:$location");
    die();
}

