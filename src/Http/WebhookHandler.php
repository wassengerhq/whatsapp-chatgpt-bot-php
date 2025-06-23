<?php

declare(strict_types=1);

namespace Wassenger\ChatGPTBot\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Wassenger\ChatGPTBot\Bot\ChatBot;
use Wassenger\ChatGPTBot\Utils\AppLogger;

class WebhookHandler
{
    private ChatBot $bot;

    public function __construct(ChatBot $bot)
    {
        $this->bot = $bot;
    }

    /**
     * Handle incoming webhook
     */
    public function handleWebhook(Request $request): Response
    {
        try {
            $body = json_decode($request->getContent(), true);

            if (!$body || !isset($body['event']) || !isset($body['data'])) {
                AppLogger::warning('Invalid webhook payload', ['body' => $body]);
                return new JsonResponse(['message' => 'Invalid payload body'], 400);
            }

            if ($body['event'] !== 'message:in:new') {
                AppLogger::debug('Ignoring webhook event', ['event' => $body['event']]);
                return new JsonResponse(['message' => 'Ignore webhook event: only message:in:new is accepted'], 202);
            }

            // Send immediate response
            $response = new JsonResponse(['ok' => true]);

            // Process message in background (simulated)
            $this->processMessageAsync($body);

            return $response;

        } catch (\Exception $e) {
            AppLogger::error('Webhook processing failed', ['error' => $e->getMessage()]);
            return new JsonResponse(['message' => 'Internal server error'], 500);
        }
    }

    /**
     * Process message asynchronously (simulated)
     */
    private function processMessageAsync(array $body): void
    {
        try {
            // In a real implementation, you might want to use a queue system
            // For now, we'll process it synchronously but log as if async
            AppLogger::debug('Processing message asynchronously', ['messageId' => $body['id'] ?? 'unknown']);

            // Load device (this should be cached or stored globally)
            $device = $this->loadDevice();
            if (!$device) {
                AppLogger::error('No active device found for message processing');
                return;
            }

            $this->bot->processMessage($body['data'], $device);

        } catch (\Exception $e) {
            AppLogger::error('Failed to process inbound message', [
                'messageId' => $body['id'] ?? 'unknown',
                'fromNumber' => $body['data']['fromNumber'] ?? 'unknown',
                'body' => substr($body['data']['body'] ?? '', 0, 100),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Load device (helper method)
     */
    private function loadDevice(): ?array
    {
        try {
            return $this->bot->getWassengerClient()->loadDevice();
        } catch (\Exception $e) {
            AppLogger::error('Failed to load device', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Handle send message endpoint
     */
    public function handleSendMessage(Request $request): Response
    {
        try {
            $body = json_decode($request->getContent(), true);

            if (!$body || !isset($body['phone']) || !isset($body['message'])) {
                return new JsonResponse(['message' => 'Invalid payload body'], 400);
            }

            $result = $this->bot->getWassengerClient()->sendMessage($body);

            if ($result) {
                return new JsonResponse($result);
            } else {
                return new JsonResponse(['message' => 'Failed to send message'], 500);
            }

        } catch (\Exception $e) {
            AppLogger::error('Send message failed', ['error' => $e->getMessage()]);

            $status = 500;
            $message = ['message' => 'Failed to send message'];

            // Try to extract more specific error information
            if (method_exists($e, 'getResponse') && $e->getResponse()) {
                $status = $e->getResponse()->getStatusCode();
                $body = $e->getResponse()->getBody()->getContents();
                $message = json_decode($body, true) ?: $message;
            }

            return new JsonResponse($message, $status);
        }
    }

    /**
     * Handle sample message endpoint
     */
    public function handleSampleMessage(Request $request): Response
    {
        try {
            $phone = $request->query->get('phone');
            $message = $request->query->get('message', 'Hello World from Wassenger!');

            $device = $this->loadDevice();
            if (!$device) {
                return new JsonResponse(['message' => 'No active device found'], 500);
            }

            $data = [
                'phone' => $phone ?: $device['phone'],
                'message' => $message,
                'device' => $device['id'],
            ];

            $result = $this->bot->getWassengerClient()->sendMessage($data);

            if ($result) {
                return new JsonResponse($result);
            } else {
                return new JsonResponse(['message' => 'Failed to send sample message'], 500);
            }

        } catch (\Exception $e) {
            AppLogger::error('Sample message failed', ['error' => $e->getMessage()]);

            $status = 500;
            $message = ['message' => 'Failed to send sample message'];

            if (method_exists($e, 'getResponse') && $e->getResponse()) {
                $status = $e->getResponse()->getStatusCode();
                $body = $e->getResponse()->getBody()->getContents();
                $message = json_decode($body, true) ?: $message;
            }

            return new JsonResponse($message, $status);
        }
    }
}
