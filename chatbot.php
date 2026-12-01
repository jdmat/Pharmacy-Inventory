<?php
session_start();
require_once "config.php";

header("Content-Type: application/json");

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== "Customer") {
    http_response_code(403);
    echo json_encode(["reply" => "Please log in as a customer."]);
    exit();
}

$question = trim($_POST['question'] ?? '');

if ($question === '') {
    echo json_encode(["reply" => "Please enter a medicine question."]);
    exit();
}

$stmt = $conn->prepare(
    "SELECT medicine_name, category, description, price,
            stock_quantity
     FROM medicines
     WHERE LOWER(medicine_name) LIKE ?
     LIMIT 1"
);

$search = "%" . strtolower($question) . "%";
$stmt->bind_param("s", $search);
$stmt->execute();

$result = $stmt->get_result();

if ($medicine = $result->fetch_assoc()) {

    if ($medicine['stock_quantity'] > 0) {
        $availability = "Available";
    } else {
        $availability = "Currently out of stock";
    }

    $reply =
        $medicine['medicine_name'] .
        " is listed in our pharmacy.\n" .
        "Category: " . ($medicine['category'] ?? "Not specified") . "\n" .
        "Price: ₱" . number_format($medicine['price'], 2) . "\n" .
        "Availability: " . $availability . ".";

    if (!empty($medicine['description'])) {
        $reply .= "\nInformation: " . $medicine['description'];
    }

    $reply .= "\n\nFor proper medicine use, possible side effects, or advice about treatment, please consult a pharmacist or doctor.";

} else {

    $reply = "I could not find a matching medicine in the pharmacy inventory. Please check the medicine name or ask a pharmacist for assistance.";

}

$stmt->close();

echo json_encode(["reply" => $reply]);
