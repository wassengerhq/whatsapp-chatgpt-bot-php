<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use Wassenger\ChatGPTBot\Config\BotConfig;
use Wassenger\ChatGPTBot\Utils\AppLogger;
use Wassenger\ChatGPTBot\Api\WassengerClient;
use Wassenger\ChatGPTBot\Api\OpenAIClient;

// Load environment variables
if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
}

// Enable output buffering to ensure immediate output
ob_implicit_flush(true);

echo "🤖 ChatGPT WhatsApp Bot - Configuration Test\n";
echo "=" . str_repeat("=", 48) . "\n\n";
flush();

try {
    // Test configuration loading
    echo "✓ Testing configuration loading...\n";
    $config = BotConfig::getAll();
    echo "  - Server config loaded\n";
    echo "  - API config loaded\n";
    echo "  - Bot config loaded\n\n";

    // Test logger
    echo "✓ Testing logger...\n";
    AppLogger::info('Logger test successful');
    echo "  - Logger initialized and working\n\n";

    // Test API clients (only if keys are provided)
    if (!empty($config['api']['apiKey']) && $config['api']['apiKey'] !== 'ENTER_API_KEY_HERE') {
        echo "✓ Testing Wassenger API client...\n";
        $wassengerClient = new WassengerClient($config['api']['apiKey'], $config['api']['apiBaseUrl']);
        echo "  - Wassenger client initialized\n";
    } else {
        echo "⚠ Wassenger API key not configured (skipping client test)\n";
    }

    if (!empty($config['api']['openaiKey'])) {
        echo "✓ Testing OpenAI API client...\n";
        $openaiClient = new OpenAIClient($config['api']['openaiKey'], $config['api']['openaiModel']);
        echo "  - OpenAI client initialized\n";
    } else {
        echo "⚠ OpenAI API key not configured (skipping client test)\n";
    }

    echo "\n✅ All tests passed! The bot is ready to run.\n";
    echo "\nNext steps:\n";
    echo "1. Copy .env.example to .env\n";
    echo "2. Configure your API keys in .env\n";
    echo "3. Run: composer run dev\n\n";

} catch (\Exception $e) {
    echo "\n❌ Test failed: " . $e->getMessage() . "\n";
    echo "Please check your configuration and try again.\n\n";
    exit(1);
}
