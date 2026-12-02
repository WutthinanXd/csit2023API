<?php
$conn = mysqli_connect("localhost", "root", "", "db_cit2023") or die("ไม่สามารถเชื่อมต่อฐานข้อมูลได้");
mysqli_select_db($conn, "db_cit2023") or die("ไม่พบฐานข้อมูล");
mysqli_query($conn, "SET NAMES UTF8");
?>