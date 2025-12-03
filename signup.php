<?php
$conn = mysqli_connect("localhost", "root", "", "foodie");

$name = $_POST['name'];
$email = $_POST['email'];
$phone = $_POST['phone'];
$password = password_hash($_POST['password'], PASSWORD_DEFAULT);

$sql = "INSERT INTO users (name, email, phone, password)
        VALUES ('$name', '$email', '$phone', '$password')";

if(mysqli_query($conn, $sql)){
    echo "SUCCESS";
} else {
    echo "ERROR";
}
?>
