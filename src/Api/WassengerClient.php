<?php

declare(strict_types=1);

namespace Wassenger\ChatGPTBot\Api;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Wassenger\ChatGPTBot\Utils\AppLogger;
use Wassenger\ChatGPTBot\Storage\MemoryStore;

class WassengerClient
{
    private Client $client;
    private string $apiKey;
    private string $baseUrl;

    public function __construct(string $apiKey, string $baseUrl = 'https://api.wassenger.com/v1')
    {
        $this->apiKey = $apiKey;
        $this->baseUrl = $baseUrl;
        $this->client = new Client([
            'base_uri' => $this->baseUrl . "/",
            'timeout' => 30,
            'headers' => [
                'Authorization' => $this->apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
        ]);
    }

    /**
     * Send a message via Wassenger API
     */
    public function sendMessage(array $data): ?array
    {
        $retries = 3;

        while ($retries > 0) {
            $retries--;

            try {
                $response = $this->client->post('messages', [
                    'json' => array_merge($data, ['enqueue' => 'never']),
                ]);

                $result = json_decode($response->getBody()->getContents(), true);
                AppLogger::debug('Message sent successfully', ['data' => $data, 'response' => $result]);
                return $result;

            } catch (RequestException $e) {
                AppLogger::error('Failed to send message', [
                    'error' => $e->getMessage(),
                    'data' => $data,
                    'retries_left' => $retries,
                ]);

                if ($retries === 0) {
                    throw $e;
                }

                // Wait before retry
                sleep(1);
            }
        }

        return null;
    }

    /**
     * Load active WhatsApp device
     */
    public function loadDevice(?string $deviceId = null): ?array
    {
        try {
            $response = $this->client->get('devices');
            $devices = json_decode($response->getBody()->getContents(), true);

            if ($deviceId && !str_contains($deviceId, ' ')) {
                foreach ($devices as $device) {
                    if ($device['id'] === $deviceId && $device['status'] === 'operative') {
                        return $device;
                    }
                }
            }

            // Return first operative device
            foreach ($devices as $device) {
                if ($device['status'] === 'operative') {
                    return $device;
                }
            }

            return null;

        } catch (RequestException $e) {
            AppLogger::error('Failed to load device', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Get team members
     */
    public function pullMembers(array $device): array
    {
        $cacheKey = "members_{$device['id']}";
        $cached = MemoryStore::getCache($cacheKey);

        if ($cached !== null) {
            return $cached;
        }

        try {
            $response = $this->client->get("devices/{$device['id']}/team");
            $members = json_decode($response->getBody()->getContents(), true);

            MemoryStore::setCache($cacheKey, $members);
            return $members;

        } catch (RequestException $e) {
            AppLogger::error('Failed to pull members', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Get labels
     */
    public function pullLabels(array $device, bool $force = false): array
    {
        $cacheKey = "labels_{$device['id']}";

        if (!$force) {
            $cached = MemoryStore::getCache($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }

        try {
            $response = $this->client->get("devices/{$device['id']}/labels");
            $labels = json_decode($response->getBody()->getContents(), true);

            MemoryStore::setCache($cacheKey, $labels);
            return $labels;

        } catch (RequestException $e) {
            AppLogger::error('Failed to pull labels', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Create missing labels
     */
    public function createLabels(array $device, array $requiredLabels): void
    {
        $existingLabels = $this->pullLabels($device);
        $existingLabelNames = array_column($existingLabels, 'name');

        $missingLabels = array_diff($requiredLabels, $existingLabelNames);

        foreach ($missingLabels as $labelName) {
            try {
                $this->client->post("devices/{$device['id']}/labels", [
                    'json' => ['name' => $labelName],
                ]);
                AppLogger::info("Created label: {$labelName}");
            } catch (RequestException $e) {
                AppLogger::error("Failed to create label: {$labelName}", ['error' => $e->getMessage()]);
            }
        }

        if (!empty($missingLabels)) {
            // Clear cache to refresh labels
            MemoryStore::clearCache("labels_{$device['id']}");
        }
    }

    /**
     * Update chat labels
     */
    public function updateChatLabels(array $data, array $device, array $labels): void
    {
        $chatId = $data['chat']['id'];
        $existingLabels = $data['chat']['labels'] ?? [];

        $newLabels = array_unique(array_merge($existingLabels, $labels));

        if (count($newLabels) > count($existingLabels)) {
            try {
                $this->client->patch("chat/{$device['id']}/chats/{$chatId}/labels", [
                    'json' => ['labels' => $newLabels],
                ]);
                AppLogger::debug('Updated chat labels', ['chatId' => $chatId, 'labels' => $newLabels]);
            } catch (RequestException $e) {
                AppLogger::error('Failed to update chat labels', ['error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Update chat metadata
     */
    public function updateChatMetadata(array $data, array $device, array $metadata): void
    {
        $chatId = $data['chat']['id'];

        try {
            $this->client->patch("chat/{$device['id']}/contacts/{$chatId}/metadata", [
                'json' => ['metadata' => $metadata],
            ]);
            AppLogger::debug('Updated chat metadata', ['chatId' => $chatId, 'metadata' => $metadata]);
        } catch (RequestException $e) {
            AppLogger::error('Failed to update chat metadata', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Assign chat to agent
     */
    public function assignChatToAgent(array $data, array $device, string $agentId): void
    {
        $chatId = $data['chat']['id'];

        try {
            $this->client->patch("chat/{$device['id']}/chats/{$chatId}/owner", [
                'json' => ['agent' => $agentId],
            ]);
            AppLogger::info("Assigned chat {$chatId} to agent {$agentId}");
        } catch (RequestException $e) {
            AppLogger::error('Failed to assign chat to agent', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Register webhook
     */
    public function registerWebhook(string $webhookUrl, array $device): ?array
    {
        try {
            // Get existing webhooks
            $response = $this->client->get('webhooks');
            $webhooks = json_decode($response->getBody()->getContents(), true);

            // Check if webhook already exists
            foreach ($webhooks as $webhook) {
                if ($webhook['url'] === $webhookUrl && $webhook['device'] === $device['id']) {
                    AppLogger::info('Webhook already exists', ['url' => $webhookUrl]);
                    return $webhook;
                }
            }

            // Delete old webhooks for this device
            foreach ($webhooks as $webhook) {
                if ($webhook['device'] === $device['id']) {
                    try {
                        $this->client->delete("webhooks/{$webhook['id']}");
                        AppLogger::info("Deleted old webhook: {$webhook['url']}");
                    } catch (RequestException $e) {
                        AppLogger::warning('Failed to delete old webhook', ['error' => $e->getMessage()]);
                    }
                }
            }

            // Create new webhook
            sleep(1); // Small delay after cleanup

            $response = $this->client->post('webhooks', [
                'json' => [
                    'url' => $webhookUrl,
                    'name' => 'Chatbot',
                    'events' => ['message:in:new'],
                    'device' => $device['id'],
                ],
            ]);

            $webhook = json_decode($response->getBody()->getContents(), true);
            AppLogger::info('Webhook registered successfully', ['url' => $webhookUrl]);
            return $webhook;

        } catch (RequestException $e) {
            AppLogger::error('Failed to register webhook', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Send typing indicator
     */
    public function sendTypingState(array $data, array $device, string $action = 'typing'): void
    {
        try {
            $this->client->post("chat/{$device['id']}/typing", [
                'json' => [
                    'action' => $action,
                    'duration' => 10,
                    'chat' => $data['fromNumber'],
                ],
            ]);
        } catch (RequestException $e) {
            AppLogger::debug('Failed to send typing state', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Download media file
     */
    public function downloadMedia(string $mediaId): ?string
    {
        try {
            $response = $this->client->get("media/{$mediaId}");
            return $response->getBody()->getContents();
        } catch (RequestException $e) {
            AppLogger::error('Failed to download media', ['mediaId' => $mediaId, 'error' => $e->getMessage()]);
            return null;
        }
    }
}
