<?php

declare(strict_types=1);

namespace Wassenger\ChatGPTBot\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Wassenger\ChatGPTBot\Bot\ChatBot;
use Wassenger\ChatGPTBot\Config\BotConfig;
use Wassenger\ChatGPTBot\Utils\AppLogger;

class Router
{
    private ChatBot $bot;
    private WebhookHandler $webhookHandler;

    public function __construct()
    {
        $this->bot = new ChatBot();
        $this->webhookHandler = new WebhookHandler($this->bot);
    }

    /**
     * Route incoming HTTP requests
     */
    public function route(Request $request): Response
    {
        $path = $request->getPathInfo();
        $method = $request->getMethod();

        AppLogger::debug('HTTP request', [
            'method' => $method,
            'path' => $path,
            'ip' => $request->getClientIp(),
        ]);

        try {
            return match (true) {
                $path === '/' && $method === 'GET' => $this->handleIndex($request),
                $path === '/webhook' && $method === 'POST' => $this->webhookHandler->handleWebhook($request),
                $path === '/message' && $method === 'POST' => $this->webhookHandler->handleSendMessage($request),
                $path === '/sample' && $method === 'GET' => $this->webhookHandler->handleSampleMessage($request),
                preg_match('/^\/files\/([a-f0-9]{15,18})$/', $path, $matches) && $method === 'GET' => $this->handleFileDownload($request, $matches[1]),
                default => $this->handleNotFound($request),
            };
        } catch (\Exception $e) {
            AppLogger::error('Request handling failed', [
                'path' => $path,
                'method' => $method,
                'error' => $e->getMessage(),
            ]);

            return new JsonResponse([
                'message' => 'Unexpected error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Handle index route
     */
    private function handleIndex(Request $request): Response
    {
        return new JsonResponse([
            'name' => 'chatbot',
            'description' => 'WhatsApp ChatGPT powered chatbot for Wassenger',
            'version' => '1.0.0',
            'endpoints' => [
                'webhook' => [
                    'path' => '/webhook',
                    'method' => 'POST',
                ],
                'sendMessage' => [
                    'path' => '/message',
                    'method' => 'POST',
                ],
                'sample' => [
                    'path' => '/sample',
                    'method' => 'GET',
                ],
            ],
        ]);
    }

    /**
     * Handle file download
     */
    private function handleFileDownload(Request $request, string $fileId): Response
    {
        $serverConfig = BotConfig::getServerConfig();
        $tempPath = $serverConfig['tempPath'] ?? '.tmp';
        $filename = $fileId . '.mp3';
        $filepath = $tempPath . '/' . $filename;

        if (!file_exists($filepath)) {
            return new JsonResponse(['message' => 'Invalid or deleted file'], 404);
        }

        $fileSize = filesize($filepath);
        if (!$fileSize) {
            return new JsonResponse(['message' => 'Invalid or deleted file'], 404);
        }

        return new StreamedResponse(
            function () use ($filepath) {
                $handle = fopen($filepath, 'rb');
                if ($handle) {
                    while (!feof($handle)) {
                        echo fread($handle, 8192);
                        flush();
                    }
                    fclose($handle);

                    // Delete file after streaming
                    if (file_exists($filepath)) {
                        unlink($filepath);
                    }
                }
            },
            200,
            [
                'Content-Type' => 'application/octet-stream',
                'Content-Length' => (string) $fileSize,
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]
        );
    }

    /**
     * Handle 404 not found
     */
    private function handleNotFound(Request $request): Response
    {
        return new JsonResponse([
            'message' => 'Not found',
            'path' => $request->getPathInfo(),
        ], 404);
    }

    /**
     * Get the ChatBot instance
     */
    public function getBot(): ChatBot
    {
        return $this->bot;
    }
}
