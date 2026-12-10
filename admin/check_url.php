<?php


$site_url = $host;
// die($site_url);
// Prepare SQL to fetch admin settings
$sql = "SELECT * FROM admin WHERE sno='1' AND site_url = ? ORDER BY sno ASC LIMIT 1";
if ($stmt = mysqli_prepare($con, $sql)) {
    mysqli_stmt_bind_param($stmt, "s", $site_url);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($row = mysqli_fetch_assoc($result)) {
        // Assign all settings
        $admin_settings = $row;
    } else {
        // No match - redirect to error page
        echo ("<script>
            window.location.href='PAGE_NOT_FOUND';
        </script>");
        exit;
    }
    mysqli_stmt_close($stmt);
} else {
    die("Database error: " . mysqli_error($con));
}

?>