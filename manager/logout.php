<?php
include('config.php');  
ob_start();
session_start();
session_destroy();
echo ("<script LANGUAGE='JavaScript'>
    window.location.href='login.php';
    </script>");
?>
