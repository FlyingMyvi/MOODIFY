<?php
$host = 'localhost';
$username = 'root';
$password = '';
$dbname = 'moodify';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function db_connect(): mysqli
{
    global $host, $username, $password, $dbname;

    $link = mysqli_connect($host, $username, $password, $dbname);
    mysqli_set_charset($link, 'utf8mb4');

    return $link;
}
