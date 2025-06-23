<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use Wassenger\ChatGPTBot\Bot\ChatBot;
use Wassenger\ChatGPTBot\Config\BotConfig;

// Load environment variables
if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
}

echo "🤖 ChatGPT Bot - Interactive Demo\n";
echo "=" . str_repeat("=", 35) . "\n\n";

try {
    // Initialize the bot
    $config = BotConfig::getAll();
    $bot = new ChatBot($config);

    echo "✅ Bot initialized successfully!\n";
    echo "💡 This demo shows how to interact with the bot programmatically.\n\n";

    // Simulate a test conversation
    $testMessages = [
        "Hello! Can you help me?",
        "What services does Wassenger offer?",
        "Can I send bulk messages with Wassenger?",
        "human" // Request human assistance
    ];

    $chatId = 'demo_chat_' . time();
    $userId = '+1234567890';

    foreach ($testMessages as $index => $message) {
        echo "👤 User: {$message}\n";

        // Create mock message data
        $messageData = [
            'id' => 'msg_' . ($index + 1),
            'body' => $message,
            'type' => 'text',
            'timestamp' => time(),
            'fromMe' => false,
            'author' => $userId,
            'chatId' => $chatId,
            'chatName' => 'Demo User',
            'device' => 'demo_device',
            'source' => 'demo'
        ];

        try {
            // Process the message
            $response = $bot->processMessage($messageData);

            if ($response) {
                echo "🤖 Bot: " . substr($response['message'], 0, 200);
                if (strlen($response['message']) > 200) {
                    echo "...";
                }
                echo "\n";

                if (isset($response['type']) && $response['type'] !== 'text') {
                    echo "📎 Media Type: " . $response['type'] . "\n";
                }

                if (isset($response['assignedToUser']) && $response['assignedToUser']) {
                    echo "👨‍💼 Chat assigned to human agent\n";
                }
            } else {
                echo "🔇 Bot: (no response)\n";
            }

        } catch (\Exception $e) {
            echo "❌ Error: " . $e->getMessage() . "\n";
        }

        echo "\n";
        usleep(500000); // Half second delay between messages
    }

    echo "📊 Demo Statistics:\n";
    echo "  • Messages processed: " . count($testMessages) . "\n";
    echo "  • Chat ID: {$chatId}\n";
    echo "  • User ID: {$userId}\n\n";

    echo "✅ Interactive demo completed!\n";
    echo "💡 To run the full webhook server, use: composer run dev\n";

} catch (\Exception $e) {
    echo "❌ Demo failed: " . $e->getMessage() . "\n";
    echo "\nPlease ensure:\n";
    echo "1. Your .env file is configured with valid API keys\n";
    echo "2. You have internet connectivity for API calls\n";
    echo "3. Your OpenAI account has sufficient credits\n\n";
    exit(1);
}
