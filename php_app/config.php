<?php
session_start();

function db(): PDO
{
    static $connection = null;

    if ($connection === null) {
        $host = 'localhost';
        $database = 'complaint_tracker';
        $username = 'root';
        $password = '';

        $connection = new PDO(
            "mysql:host=$host;dbname=$database;charset=utf8mb4",
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    }

    return $connection;
}
