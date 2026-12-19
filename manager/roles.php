<?php
include('header.php');
http_response_code(403);
echo "<script>alert('Access Denied: Roles & Privilege Management is restricted strictly to Super Admin.');window.location.href='index.php';</script>";
exit;
