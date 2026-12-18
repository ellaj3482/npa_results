<?php

/*
 * validatepin.php  (optimised version)
 *
 * Same job as before: checks a student's PIN, class and exam year before the
 * results page is opened. Every message and every JSON key is unchanged.
 *
 * What changed:
 *   - One narrow query (std_id, current_class) instead of two SELECT * queries
 *     (check_exist + collect_user_data) for the same PIN.
 *   - The exam year (session) is checked for safe characters before it is used to
 *     build a table name. Before, it went straight into the SQL.
 *   - POST values are read safely (no notices if one is missing).
 *   - A database error now answers "please try again" instead of "Invalid PIN".
 *   - JSON content type and no-store headers.
 */

if($_SERVER["REQUEST_METHOD"] =="POST"){
 
  $root = $_SERVER["DOCUMENT_ROOT"];
  require $root.'/page_init.php';

  if(!headers_sent()){
     header('Content-Type: application/json; charset=utf-8');
     header('Cache-Control: no-store');
  }

  if(!function_exists("vp_respond")){

     function vp_respond($status,$error,$message,$pin){

        echo json_encode([
           "status" => $status,
           "error" => $error,
           "message" => $message,
           "pin" => $pin
        ]);
        exit();
     }
  }

  /*
   * Extra guidance for a PIN that failed. Only used on PIN related failures.
   *   - PIN has small letters       -> "Please use capital letters"
   *   - PIN has I, O, Z, 0, 1 or 2  -> "Please contact the ICT department"
   * Every PIN failure also gets a button that opens the ICT help link.
   */
  if(!function_exists("vp_pin_hint")){

     function vp_pin_hint($pin,$message){

        $extra = [];

        if(preg_match('/[a-z]/',$pin)){

           $extra[] = "Please use capital letters.";
        }

        if(preg_match('/[IOZ012]/i',$pin)){

           $extra[] = "Please contact the ICT department.";
        }

        $text = trim($message." ".implode(" ",$extra));

        // the message is shown with innerHTML on the page, so escape the text
        return htmlspecialchars($text,ENT_QUOTES,'UTF-8')
           .'<br><a href="https://wa.link/893650" class="pin-help-btn" target="_blank" rel="noopener noreferrer">CONTACT ICT ON WHATSAPP</a>';
     }
  }

  $btn = trim($_POST["submit_button_name"] ?? "");
  $pin = trim($_POST["std_pin"] ?? "");
  $view_class = trim($_POST["view_class"] ?? "");
  $session = trim($_POST["session"] ?? "");

  if($btn == "check_pin"){
 
     if(!$pin){

        vp_respond("failed","Empty Input","Please enter your PIN","unverified");

     }
     elseif(!$view_class){

        vp_respond("failed","Empty Input","Please select student's class","unverified");

     }
     elseif(!$session){

        vp_respond("failed","Empty Input","Please select exam year","unverified");

     }
     elseif(!preg_match('/^[A-Za-z0-9]{8}$|^[A-Za-z0-9]{10}$/', $pin)){

        vp_respond("failed","Pin format",vp_pin_hint($pin,"Invalid PIN format"),"unverified");

     }
     elseif(!preg_match('/^[A-Za-z0-9_\/]+$/', $session)){

        // the year is used to build a table name, so only safe characters are allowed
        vp_respond("failed","Empty Input","Please select exam year","unverified");

     }
     else{

        // one narrow query for the PIN
        $std = null;

        try{

           $stmt = mysqli_prepare($conn,"SELECT std_id, current_class FROM students WHERE std_pin = ? LIMIT 1");

           if(!$stmt){
              throw new Exception("prepare failed");
           }

           mysqli_stmt_bind_param($stmt,"s",$pin);
           mysqli_stmt_execute($stmt);

           $res = mysqli_stmt_get_result($stmt);
           $std = mysqli_fetch_assoc($res);

           mysqli_free_result($res);
           mysqli_stmt_close($stmt);

        }
        catch(Throwable $e){

           vp_respond("failed","Database Error","Please try again","unverified");

        }

        if(!$std){

           vp_respond("failed","Validility",vp_pin_hint($pin,"Invalid PIN"),"invalid");

        }

        //coherency check
        $std_id = $std["std_id"];
        $current_class = null_check($std["current_class"],"Unknown");

        if($view_class == $current_class){

           vp_respond("success","None","PIN verified","valid");

        }
        else{

           //match std previous classes using result db
           $resultTable = form_table_name("results_",$session);

           if(check_exist2($conn,$resultTable,"std_id","class",$std_id,$view_class,"is")){

              vp_respond("success","None","PIN verified","valid");

           }
           elseif($current_class === "Graduated" && preg_match('/^SS 3[A-Z]$/i', $view_class)){

              vp_respond("success","None","PIN verified","valid");

           }
           else{

              vp_respond("failed","coherency",vp_pin_hint($pin,"Incoherent student's details"),"invalid");

           }
        }
     }
  }
  else{

     vp_respond("failed","Button Name","Unrecognized button name","unverified");

  }
}
else{
    
  $response = [
     "status" => "failed",
     "error" => "REQUEST_METHOD",
     "message" => "Unknown Request method",
  ];
  echo json_encode($response);
  exit();   
    
}
