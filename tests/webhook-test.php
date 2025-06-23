<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Wassenger\ChatGPTBot\Http\Router;
use Symfony\Component\HttpFoundation\Request;

// Enable output buffering
ob_implicit_flush(true);

echo "🔗 ChatGPT WhatsApp Bot - Webhook Test\n";
echo "=" . str_repeat("=", 40) . "\n\n";

// Example webhook payload for testing
$testPayload = [
    'event' => 'message:in:new',
    'data' => [
        'id' => 'test_message_' . time(),
        'body' => 'Hello bot! This is a test message.',
        'type' => 'text',
        'timestamp' => time(),
        'fromMe' => false,
        'author' => '+1234567890',
        'chatId' => 'test_chat_123',
        'chatName' => 'Test User',
        'device' => 'test_device_123',
        'source' => 'web'
    ]
];

try {
    echo "✓ Creating test webhook request...\n";

    // Create a test request
    $request = Request::create(
        '/webhook',
        'POST',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'test_signature',
        ],
        json_encode($testPayload)
    );

    echo "  - Request created with test payload\n";
    echo "  - Event: " . $testPayload['event'] . "\n";
    echo "  - Message: " . $testPayload['data']['body'] . "\n\n";

    echo "✓ Initializing router...\n";
    $router = new Router();
    echo "  - Router initialized\n\n";

    echo "✓ Processing webhook request...\n";
    $response = $router->route($request);

    echo "  - Status Code: " . $response->getStatusCode() . "\n";
    echo "  - Response: " . $response->getContent() . "\n\n";

    if ($response->getStatusCode() === 200) {
        echo "✅ Webhook test completed successfully!\n";
    } else {
        echo "⚠️  Webhook returned non-200 status code\n";
    }

} catch (\Exception $e) {
    echo "\n❌ Webhook test failed: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n\n";
    exit(1);
}

echo "\n📝 Test payload used:\n";
echo json_encode($testPayload, JSON_PRETTY_PRINT) . "\n";
