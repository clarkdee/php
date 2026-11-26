<?php

$host = 'localhost'; 
$dbname = 'membership';
$username = 'root';
$password = 'Clarkdee_v1';
$port = '3306';
$charset = 'utf8mb4';

$options = [
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
];

$dsn = "mysql:host=$host;dbname=$dbname;port=$port;charset=$charset";

// Nothing is printed here: any output before header('Location: ...') would break the redirects.
try{
    $db = new PDO($dsn, $username, $password, $options);
} catch(PDOException $error){
    error_log("DB connection error: " . $error->getMessage());
    $db = null;
}

