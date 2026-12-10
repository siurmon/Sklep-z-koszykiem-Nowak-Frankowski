<?php

// Polaczenie z baza przez PDO. Nie wpisujemy hasla na sztywno w PHP.
function polaczZBaza() {
    $host = getenv('DB_HOST') ?: 'db';
    $port = getenv('DB_PORT') ?: '5432';
    $nazwa = getenv('DB_NAME') ?: 'sklep';
    $user = getenv('DB_USER') ?: 'sklep';
    $haslo = getenv('DB_PASSWORD') ?: '';

    return new PDO(
        "pgsql:host=$host;port=$port;dbname=$nazwa;connect_timeout=2",
        $user,
        $haslo,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}
