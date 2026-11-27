<?php

require_once __DIR__ . "/../config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Method not allowed.");
}

$id = trim((string) ($_POST["id"] ?? ""));
$status = trim((string) ($_POST["status"] ?? ""));
$priority = trim((string) ($_POST["priority"] ?? ""));
$assignedToInput = trim((string) ($_POST["assigned_to"] ?? ""));

$allowedStatuses = [
    "new",
    "open",
    "pending",
    "closed"
];

$allowedPriorities = [
    "low",
    "medium",
    "high"
];

if (
    $id === ""
    || !ctype_digit($id)
    || !in_array($status, $allowedStatuses, true)
    || !in_array($priority, $allowedPriorities, true)
) {
    http_response_code(400);
    exit("Invalid request.");
}

$assignedTo = null;

if ($assignedToInput !== "") {
    if (!ctype_digit($assignedToInput)) {
        http_response_code(400);
        exit("Invalid employee assignment.");
    }

    $employeeStatement = $pdo->prepare(
        "SELECT id
         FROM employees
         WHERE id = ?
         LIMIT 1"
    );

    $employeeStatement->execute([
        (int) $assignedToInput
    ]);

    if (!$employeeStatement->fetch()) {
        http_response_code(400);
        exit("Selected employee does not exist.");
    }

    $assignedTo = (int) $assignedToInput;
}

$requestStatement = $pdo->prepare(
    "SELECT id
     FROM requests
     WHERE id = ?
     LIMIT 1"
);

$requestStatement->execute([
    (int) $id
]);

if (!$requestStatement->fetch()) {
    http_response_code(404);
    exit("Request not found.");
}

$updateStatement = $pdo->prepare(
    "UPDATE requests
     SET
        status = ?,
        priority = ?,
        assigned_to = ?,
        updated_at = NOW()
     WHERE id = ?"
);

$updateStatement->execute([
    $status,
    $priority,
    $assignedTo,
    (int) $id
]);

header("Location: /dashboard.php");
exit;