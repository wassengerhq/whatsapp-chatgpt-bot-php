<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Wassenger\ChatGPTBot\Http\Router;
use Wassenger\ChatGPTBot\Config\BotConfig;
use Wassenger\ChatGPTBot\Utils\AppLogger;
use Wassenger\ChatGPTBot\Utils\NgrokTunnel;

// Load environment variables
if (file_exists(__DIR__ . '/../.env')) {
    $dotenv = Dotenv::createImmutable(__DIR__ . '/..');
    $dotenv->load();
}

// Configuration
$config = BotConfig::getAll();
$serverConfig = $config['server'];
$apiConfig = $config['api'];

/**
 * Validate configuration
 */
function validateConfig(array $apiConfig): void
{
    if (empty($apiConfig['apiKey']) || strlen($apiConfig['apiKey']) < 60) {
        AppLogger::critical('Please sign up in Wassenger and obtain your API key: https://app.wassenger.com/apikeys');
    }

    if (empty($apiConfig['openaiKey']) || strlen($apiConfig['openaiKey']) < 45) {
        AppLogger::critical('Missing required OpenAI API key: please sign up for free and obtain your API key: https://platform.openai.com/account/api-keys');
    }
}

/**
 * Create Ngrok tunnel for development
 */
function createTunnel(array $serverConfig): string
{
    if (empty($serverConfig['ngrokToken'])) {
        AppLogger::critical('Ngrok token is required for development mode. Get one from: https://ngrok.com/signup');
    }

    $ngrok = new NgrokTunnel($serverConfig['ngrokToken']);
    return $ngrok->create($serverConfig['port'], $serverConfig['ngrokPath']);
}

/**
 * Initialize device and webhook
 */
function initializeBot(Router $router, array $serverConfig): array
{
    $bot = $router->getBot();
    $wassengerClient = $bot->getWassengerClient();

    // Load WhatsApp device
    try {
        $device = $wassengerClient->loadDevice($serverConfig['device'] ?? null);

        if (!$device || $device['status'] !== 'operative') {
            AppLogger::critical('No active WhatsApp numbers in your account. Please connect a WhatsApp number in your Wassenger account: https://app.wassenger.com/create');
        }

        if ($device['session']['status'] !== 'online') {
            AppLogger::critical("WhatsApp number ({$device['alias']}) is not online. Please make sure the WhatsApp number in your Wassenger account is properly connected: https://app.wassenger.com/{$device['id']}/scan");
        }

        if ($device['billing']['subscription']['product'] !== 'io') {
            AppLogger::critical("WhatsApp number plan ({$device['alias']}) does not support inbound messages. Please upgrade the plan here: https://app.wassenger.com/{$device['id']}/plan?product=io");
        }

        AppLogger::info('Using WhatsApp connected number', [
            'phone' => $device['phone'],
            'alias' => $device['alias'],
            'id' => $device['id'],
        ]);

        return $device;

    } catch (\Exception $e) {
        if (strpos($e->getMessage(), '403') !== false) {
            AppLogger::critical('Unauthorized API key. Please check your Wassenger API key and make sure it is valid: https://app.wassenger.com/apikeys');
        }
        if (strpos($e->getMessage(), '404') !== false) {
            AppLogger::critical('API endpoint not found. Please check the API base URL configuration');
        }
        AppLogger::critical('Failed to load WhatsApp number: ' . $e->getMessage());
    }
}

/**
 * Setup webhook
 */
function setupWebhook(Router $router, array $device, array $serverConfig): void
{
    $bot = $router->getBot();
    $wassengerClient = $bot->getWassengerClient();

    if ($serverConfig['production']) {
        AppLogger::info('Validating webhook endpoint...');

        if (empty($serverConfig['webhookUrl'])) {
            AppLogger::critical('Webhook URL is required for production mode. Please set WEBHOOK_URL environment variable');
        }

        $webhook = $wassengerClient->registerWebhook($serverConfig['webhookUrl'], $device);
        if (!$webhook) {
            AppLogger::critical('Failed to register webhook in production mode');
        }

        AppLogger::info('Using webhook endpoint in production mode', ['url' => $webhook['url']]);
    } else {
        AppLogger::info('Registering webhook tunnel...');

        $tunnel = empty($serverConfig['webhookUrl']) ? createTunnel($serverConfig) : $serverConfig['webhookUrl'];
        $webhookUrl = $tunnel . '/webhook';

        $webhook = $wassengerClient->registerWebhook($webhookUrl, $device);
        if (!$webhook) {
            AppLogger::critical('Failed to register webhook tunnel');
        }

        AppLogger::info('Webhook tunnel registered', ['url' => $webhookUrl]);
    }
}

/**
 * Create temporary directory
 */
function createTempDirectory(string $tempPath): void
{
    if (!is_dir($tempPath)) {
        if (!mkdir($tempPath, 0755, true)) {
            AppLogger::critical("Failed to create temporary directory: {$tempPath}");
        }
    }
}

/**
 * Setup labels and members
 */
function setupLabelsAndMembers(Router $router, array $device): void
{
    $bot = $router->getBot();
    $wassengerClient = $bot->getWassengerClient();
    $config = BotConfig::getAll();

    try {
        // Pre-load device labels and team members
        $members = $wassengerClient->pullMembers($device);
        $wassengerClient->pullLabels($device);

        // Create labels if they don't exist
        $requiredLabels = array_merge(
            $config['setLabelsOnBotChats'] ?? [],
            $config['setLabelsOnUserAssignment'] ?? []
        );

        if (!empty($requiredLabels)) {
            $wassengerClient->createLabels($device, $requiredLabels);
        }

        AppLogger::info('Labels and members setup completed');

    } catch (\Exception $e) {
        AppLogger::error('Failed to setup labels and members', ['error' => $e->getMessage()]);
    }
}

/**
 * Start development server
 */
function startDevServer(int $port): void
{
    AppLogger::info("Starting development server on port {$port}");
    echo "🚀 Starting development server on http://localhost:{$port}\n";
    echo "📋 Server logs will appear below. Press Ctrl+C to stop.\n\n";

    $command = sprintf(
        'php -S localhost:%d -t %s %s',
        $port,
        __DIR__,
        __FILE__
    );

    // Use passthru to keep the process alive and show output
    passthru($command);
}

/**
 * Initialize bot services (one-time setup)
 */
function initializeBotServices(): void
{
    echo "🔧 Loading configuration...\n";
    $config = BotConfig::getAll();
    $serverConfig = $config['server'];
    $apiConfig = $config['api'];

    echo "✅ Validating configuration...\n";
    // Validate configuration
    validateConfig($apiConfig);

    echo "📁 Creating temporary directory...\n";
    // Create temporary directory
    createTempDirectory($serverConfig['tempPath']);

    echo "🤖 Initializing ChatBot and Router...\n";
    // Create router and initialize bot
    $router = new Router();

    echo "📱 Loading WhatsApp device...\n";
    $device = initializeBot($router, $serverConfig);

    echo "🏷️ Setting up labels and members...\n";
    setupLabelsAndMembers($router, $device);

    echo "🔗 Setting up webhook...\n";
    setupWebhook($router, $device, $serverConfig);

    AppLogger::info('Bot services initialized successfully');
    echo "✅ Bot services initialization completed!\n";
}

/**
 * Main application logic
 */
function main(): void
{
    // Check if running in development mode with built-in server
    if (getenv('DEV') === 'true') {
        if (php_sapi_name() === 'cli') {
            echo "🚀 Starting ChatGPT WhatsApp Bot in development mode...\n";

            // CLI mode: Initialize bot services and start development server

            // Register shutdown handler for Ngrok cleanup
            NgrokTunnel::registerShutdownHandler();

            echo "📋 Initializing bot services...\n";

            // Initialize the bot services first
            initializeBotServices();

            echo "🎯 Bot services initialized successfully!\n";

            // Now start the development server (this will block and keep running)
            $config = BotConfig::getAll();
            startDevServer($config['server']['port']);
            return;
        }
    }

    // Production mode or other scenarios
    $config = BotConfig::getAll();
    AppLogger::info("For production use, please configure Apache or Nginx to serve the public/ directory");
    AppLogger::info("Make sure the web server can handle POST requests to /webhook on port {$config['server']['port']}");
}

// Main execution logic
if (php_sapi_name() === 'cli') {
    // CLI mode - run main application
    try {
        main();
    } catch (\Exception $e) {
        AppLogger::error('Application failed', ['error' => $e->getMessage()]);
        echo "Error: " . $e->getMessage() . "\n";
        exit(1);
    }
} else {
    // HTTP request mode (built-in server or web server)
    try {
        $router = new Router();
        $request = Request::createFromGlobals();
        $response = $router->route($request);
        $response->send();
    } catch (\Exception $e) {
        AppLogger::error('Request handling failed', ['error' => $e->getMessage()]);
        http_response_code(500);
        echo json_encode(['message' => 'Internal server error']);
    }
}
