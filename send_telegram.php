<?php
$botToken = "YOUR_BOT_TOKEN"; // Get this from BotFather
$chatId = "YOUR_CHAT_ID";   // The ID of the chat where the invoice will be sent

if (isset($_POST['invoice_url'])) {
    $invoiceUrl = $_POST['invoice_url'];
    $message = "New Invoice Generated: " . $invoiceUrl;
    $url = "https://api.telegram.org/bot" . $botToken . "/sendMessage?chat_id=" . $chatId . "&text=" . urlencode($message);

    file_get_contents($url); // Send the message
    echo json_encode(['success' => true]);
}
?>