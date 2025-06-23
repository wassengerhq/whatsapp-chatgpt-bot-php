<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use Wassenger\ChatGPTBot\Config\BotConfig;
use Wassenger\ChatGPTBot\Api\WassengerClient;
use Wassenger\ChatGPTBot\Api\OpenAIClient;
use Wassenger\ChatGPTBot\Utils\AppLogger;

// Load environment variables
if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
}

// Enable output buffering
ob_implicit_flush(true);

echo "🌐 ChatGPT WhatsApp Bot - API Connection Test\n";
echo "=" . str_repeat("=", 50) . "\n\n";

try {
    $config = BotConfig::getAll();
    $apiConfig = $config['api'];

    // Test Wassenger API
    if (!empty($apiConfig['apiKey']) && $apiConfig['apiKey'] !== 'ENTER_API_KEY_HERE') {
        echo "🔗 Testing Wassenger API connection...\n";

        $wassengerClient = new WassengerClient($apiConfig['apiKey'], $apiConfig['apiBaseUrl']);

        try {
            $device = $wassengerClient->loadDevice();

            if ($device) {
                echo "  ✅ Successfully connected to Wassenger API\n";
                echo "  📱 Device found: " . ($device['alias'] ?? 'Unknown') . "\n";
                echo "  📞 Phone: " . ($device['phone'] ?? 'Unknown') . "\n";
                echo "  🟢 Status: " . ($device['status'] ?? 'Unknown') . "\n";
                echo "  🔌 Session: " . ($device['session']['status'] ?? 'Unknown') . "\n\n";
            } else {
                echo "  ⚠️  No devices found in Wassenger account\n\n";
            }

        } catch (\Exception $e) {
            echo "  ❌ Wassenger API test failed: " . $e->getMessage() . "\n\n";
        }

    } else {
        echo "⚠️  Wassenger API key not configured\n";
        echo "  Please set API_KEY in your .env file\n\n";
    }

    // Test OpenAI API
    if (!empty($apiConfig['openaiKey'])) {
        echo "🤖 Testing OpenAI API connection...\n";

        $openaiClient = new OpenAIClient($apiConfig['openaiKey'], $apiConfig['openaiModel']);

        try {
            $testMessages = [
                ['role' => 'user', 'content' => 'Hello! This is a test message. Please respond with "API test successful".']
            ];
            $response = $openaiClient->createChatCompletion($testMessages);

            if ($response && !empty($response['content'])) {
                echo "  ✅ Successfully connected to OpenAI API\n";
                echo "  🤖 Model: " . $apiConfig['openaiModel'] . "\n";
                echo "  💬 Test response: " . substr($response['content'], 0, 100) . "...\n\n";
            } else {
                echo "  ⚠️  OpenAI API returned empty response\n\n";
            }

        } catch (\Exception $e) {
            echo "  ❌ OpenAI API test failed: " . $e->getMessage() . "\n\n";
        }

    } else {
        echo "⚠️  OpenAI API key not configured\n";
        echo "  Please set OPENAI_API_KEY in your .env file\n\n";
    }

    // Test logging
    echo "📝 Testing logging system...\n";
    AppLogger::info('API connection test completed');
    echo "  ✅ Logging system working correctly\n\n";

    echo "✅ API connection tests completed!\n\n";

    echo "📋 Configuration Summary:\n";
    echo "  • Wassenger API: " . (!empty($apiConfig['apiKey']) && $apiConfig['apiKey'] !== 'ENTER_API_KEY_HERE' ? '✅ Configured' : '❌ Not configured') . "\n";
    echo "  • OpenAI API: " . (!empty($apiConfig['openaiKey']) ? '✅ Configured' : '❌ Not configured') . "\n";
    echo "  • API Base URL: " . $apiConfig['apiBaseUrl'] . "\n";
    echo "  • OpenAI Model: " . $apiConfig['openaiModel'] . "\n";

} catch (\Exception $e) {
    echo "\n❌ API connection test failed: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n\n";
    exit(1);
}
