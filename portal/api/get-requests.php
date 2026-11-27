<?php

header("Content-Type: application/json");

require_once __DIR__ . "/../config/database.php";

try {

    $sql = "
        SELECT
    requests.id,
    requests.status,
    requests.priority,
    requests.lodge,
    requests.room_type,
    requests.booking_start,
    requests.booking_end,
    requests.additional_information,
    requests.created_at,

    contacts.name,
    contacts.email,
    contacts.phone

FROM requests

LEFT JOIN contacts
    ON requests.contact_id = contacts.id

ORDER BY requests.created_at DESC
    ";

    $stmt = $pdo->query($sql);

    $requests = $stmt->fetchAll();

    echo json_encode([
        "success" => true,
        "count" => count($requests),
        "data" => $requests
    ]);

} catch (PDOException $e) {

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "error" => $e->getMessage()
    ]);
}