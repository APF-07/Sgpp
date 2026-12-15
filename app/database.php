<?php
declare(strict_types=1);

const ROLES = [
    'director' => 'Director',
    'jefe' => 'Jefe de prácticas',
    'supervisor' => 'Supervisor de prácticas',
    'estudiante' => 'Estudiante',
];

function database(): PDO
{
    $host = getenv('SGPP_DB_HOST') ?: '127.0.0.1';
    $port = getenv('SGPP_DB_PORT') ?: '3306';
    $name = getenv('SGPP_DB_NAME') ?: 'sgpp';

    return new PDO(
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
        getenv('SGPP_DB_USER') ?: 'root',
        getenv('SGPP_DB_PASSWORD') ?: '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}
