<?php
echo "Starting API test...\n";
flush();

require_once __DIR__ . '/../vendor/autoload.php';
echo "Autoloader loaded\n";
flush();

use Wassenger\ChatGPTBot\Config\BotConfig;
echo "BotConfig imported\n";
flush();

$config = BotConfig::getAll();
echo "Config loaded successfully\n";
echo "API key present: " . (isset($config['api']['apiKey']) ? 'YES' : 'NO') . "\n";
echo "OpenAI key present: " . (isset($config['api']['openaiKey']) ? 'YES' : 'NO') . "\n";
flush();

echo "Test completed successfully!\n";
