<?php

require_once __DIR__ . "/../config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

$requestId = filter_input(
    INPUT_POST,
    "request_id",
    FILTER_VALIDATE_INT
);

$noteText = trim($_POST["note_text"] ?? "");

if (!$requestId || $requestId < 1) {
    http_response_code(400);
    exit("Invalid request ID.");
}

if ($noteText === "") {
    http_response_code(400);
    exit("Note cannot be empty.");
}

if (mb_strlen($noteText) > 2000) {
    http_response_code(400);
    exit("Note must be 2,000 characters or fewer.");
}

try {
    $requestStatement = $pdo->prepare(
        "SELECT id
         FROM requests
         WHERE id = ?
         LIMIT 1"
    );

    $requestStatement->execute([$requestId]);

    if (!$requestStatement->fetch()) {
        http_response_code(404);
        exit("Request not found.");
    }

    $insertStatement = $pdo->prepare(
        "INSERT INTO request_notes (
            request_id,
            note_text
        )
        VALUES (?, ?)"
    );

    $insertStatement->execute([
        $requestId,
        $noteText
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    exit("Could not save note.");
}

header("Location: /dashboard.php?note_saved=1");
exit;