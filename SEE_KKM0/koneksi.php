<?php
$host     = "localhost";
$user     = "root";
$password = ""; // Sesuaikan jika MySQL di laptop teman memakai password
$database = "menu_kkm0";

$conn = mysqli_connect($host, $user, $password, $database);

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}
?>
