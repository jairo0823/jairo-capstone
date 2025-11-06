<?php
use Twilio\Rest\Client;

require __DIR__ . "/vendor/autoload.php";

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

try {
    $number = $_POST["number"] ?? '';
    $message = $_POST["message"] ?? '';

    if (empty($number) || empty($message)) {
        throw new Exception("Number and message are required.");
    }

    $account_id = "AC88d81cf378fa19078a2a99c8bc7fcf15";
    $auth_token = "79c311eca6ff5c22965db06a0391cd1c";
    $client = new Client($account_id, $auth_token);
    $twilio_number = "+639926265229";

    try {
        $client->messages->create(
            $number,
            [
                "from" => $twilio_number,
                "body" => $message
            ]
        );
        $response['success'] = true;
        $response['message'] = "Message sent via Twilio.";
    } catch (Exception $e) {
        $response['message'] = "Twilio error: " . $e->getMessage();
    }
} catch (Exception $e) {
    $response['message'] = "Error: " . $e->getMessage();
}

echo json_encode($response);
?>
