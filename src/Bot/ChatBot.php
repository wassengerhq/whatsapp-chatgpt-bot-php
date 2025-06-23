<?php

declare(strict_types=1);

namespace Wassenger\ChatGPTBot\Bot;

use Wassenger\ChatGPTBot\Api\OpenAIClient;
use Wassenger\ChatGPTBot\Api\WassengerClient;
use Wassenger\ChatGPTBot\Config\BotConfig;
use Wassenger\ChatGPTBot\Storage\MemoryStore;
use Wassenger\ChatGPTBot\Utils\AppLogger;

class ChatBot
{
    private OpenAIClient $openaiClient;
    private WassengerClient $wassengerClient;
    private FunctionHandler $functionHandler;
    private array $config;

    public function __construct()
    {
        $this->config = BotConfig::getAll();
        $apiConfig = $this->config['api'];

        $this->openaiClient = new OpenAIClient($apiConfig['openaiKey'], $apiConfig['openaiModel']);
        $this->wassengerClient = new WassengerClient($apiConfig['apiKey'], $apiConfig['apiBaseUrl']);
        $this->functionHandler = new FunctionHandler();

        // Set cache TTL
        MemoryStore::setCacheTTL($this->config['cacheTTL']);
    }

    /**
     * Determine if a message can be replied by the bot
     */
    private function canReply(array $data, array $device): bool
    {
        $chat = $data['chat'];

        // Skip chat if already assigned to a team member
        if (!empty($chat['owner']['agent'])) {
            AppLogger::debug('Skipping chat assigned to agent', ['chatId' => $chat['id']]);
            return false;
        }

        // Skip messages from the same number: prevent self-reply loops
        if ($chat['fromNumber'] === $device['phone']) {
            AppLogger::debug('Skipping message from same device number');
            return false;
        }

        // Skip messages from group chats and channels
        if ($chat['type'] !== 'chat') {
            AppLogger::debug('Skipping non-chat message', ['type' => $chat['type']]);
            return false;
        }

        // Skip replying chat if it has blacklisted labels
        if (!empty($this->config['skipChatWithLabels']) && !empty($chat['labels'])) {
            $hasBlacklistedLabel = !empty(array_intersect($chat['labels'], $this->config['skipChatWithLabels']));
            if ($hasBlacklistedLabel) {
                AppLogger::debug('Skipping chat with blacklisted labels', ['labels' => $chat['labels']]);
                return false;
            }
        }

        // Only reply to whitelisted numbers, when applicable
        if (!empty($this->config['numbersWhitelist']) && !empty($chat['fromNumber'])) {
            if (!in_array($chat['fromNumber'], $this->config['numbersWhitelist'])) {
                AppLogger::debug('Skipping non-whitelisted number', ['number' => $chat['fromNumber']]);
                return false;
            }
        }

        // Skip blacklisted numbers
        if (!empty($this->config['numbersBlacklist']) && !empty($chat['fromNumber'])) {
            if (in_array($chat['fromNumber'], $this->config['numbersBlacklist'])) {
                AppLogger::debug('Skipping blacklisted number', ['number' => $chat['fromNumber']]);
                return false;
            }
        }

        // Skip banned chats
        if (in_array($chat['status'] ?? '', ['banned']) || in_array($chat['waStatus'] ?? '', ['banned'])) {
            AppLogger::debug('Skipping banned chat');
            return false;
        }

        // Skip blocked contacts
        if (($chat['contact']['status'] ?? '') === 'blocked') {
            AppLogger::debug('Skipping blocked contact');
            return false;
        }

        // Skip archived chats
        if ($this->config['skipArchivedChats'] &&
            (in_array($chat['status'] ?? '', ['archived']) || in_array($chat['waStatus'] ?? '', ['archived']))) {
            AppLogger::debug('Skipping archived chat');
            return false;
        }

        return true;
    }

    /**
     * Check if chat has exceeded quota
     */
    private function hasChatMetadataQuotaExceeded(array $chat): bool
    {
        $metadata = $chat['contact']['metadata'] ?? [];
        foreach ($metadata as $item) {
            if ($item['key'] === 'bot:chatgpt:status' && $item['value'] === 'too_many_messages') {
                return true;
            }
        }
        return false;
    }

    /**
     * Check chat message quota
     */
    private function hasChatMessagesQuota(array $chat): bool
    {
        $limits = $this->config['limits'];
        return MemoryStore::hasChatMessagesQuota(
            $chat['id'],
            $limits['maxMessagesPerChat'],
            $limits['maxMessagesPerChatCounterTime']
        );
    }

    /**
     * Update chat when quota exceeded
     */
    private function updateChatOnMessagesQuota(array $data, array $device): void
    {
        $chat = $data['chat'];

        if ($this->hasChatMetadataQuotaExceeded($chat)) {
            return;
        }

        try {
            // Try to assign to an agent and update metadata
            $this->assignChatToAgent($data, $device, true);

            $this->wassengerClient->updateChatMetadata($data, $device, [
                ['key' => 'bot:chatgpt:status', 'value' => 'too_many_messages'],
            ]);
        } catch (\Exception $e) {
            AppLogger::error('Failed to update chat on quota exceeded', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Assign chat to available agent
     */
    private function assignChatToAgent(array $data, array $device, bool $force = false): void
    {
        if (!$this->config['enableMemberChatAssignment'] && !$force) {
            return;
        }

        try {
            $members = $this->wassengerClient->pullMembers($device);
            $eligibleMembers = $this->filterEligibleMembers($members);

            if (empty($eligibleMembers)) {
                AppLogger::warning('No eligible members available for assignment');
                return;
            }

            // Select random member
            $selectedMember = $eligibleMembers[array_rand($eligibleMembers)];

            $this->wassengerClient->assignChatToAgent($data, $device, $selectedMember['id']);

            // Set assignment metadata
            if (!empty($this->config['setMetadataOnAssignment'])) {
                $metadata = [];
                foreach ($this->config['setMetadataOnAssignment'] as $item) {
                    $value = $item['value'] === 'datetime' ? date('c') : $item['value'];
                    $metadata[] = ['key' => $item['key'], 'value' => $value];
                }
                $this->wassengerClient->updateChatMetadata($data, $device, $metadata);
            }

            // Send assignment message
            $this->sendMessage([
                'phone' => $data['fromNumber'],
                'message' => $this->config['templateMessages']['chatAssigned'],
                'device' => $device['id'],
            ]);

        } catch (\Exception $e) {
            AppLogger::error('Failed to assign chat to agent', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Filter eligible members for assignment
     */
    private function filterEligibleMembers(array $members): array
    {
        return array_filter($members, function ($member) {
            // Check if member is active
            if ($member['status'] !== 'active') {
                return false;
            }

            // Check role restrictions
            if (!empty($this->config['skipTeamRolesFromAssignment'])) {
                if (in_array($member['role'], $this->config['skipTeamRolesFromAssignment'])) {
                    return false;
                }
            }

            // Check team whitelist/blacklist
            if (!empty($this->config['teamWhitelist'])) {
                if (!in_array($member['id'], $this->config['teamWhitelist'])) {
                    return false;
                }
            }

            if (!empty($this->config['teamBlacklist'])) {
                if (in_array($member['id'], $this->config['teamBlacklist'])) {
                    return false;
                }
            }

            // Check if only online members should be assigned
            if ($this->config['assignOnlyToOnlineMembers']) {
                if (($member['presence'] ?? 'offline') !== 'online') {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * Send message via Wassenger
     */
    private function sendMessage(array $data): ?array
    {
        return $this->wassengerClient->sendMessage($data);
    }

    /**
     * Process incoming message
     */
    public function processMessage(array $data, array $device): void
    {
        try {
            // Check if we can reply to this message
            if (!$this->canReply($data, $device)) {
                return;
            }

            $chat = $data['chat'];
            $chatId = $chat['id'];

            // Check message quota
            if (!$this->hasChatMessagesQuota($chat)) {
                $this->updateChatOnMessagesQuota($data, $device);
                AppLogger::info('Chat quota exceeded', ['chatId' => $chatId]);
                return;
            }

            // Check if quota was previously exceeded
            if ($this->hasChatMetadataQuotaExceeded($chat)) {
                AppLogger::info('Chat quota previously exceeded', ['chatId' => $chatId]);
                return;
            }

            // Increment message count
            MemoryStore::incrementMessageCount($chatId);

            // Process different message types
            $body = $this->extractMessageBody($data);

            AppLogger::info('Processing inbound message', [
                'chatId' => $chatId,
                'type' => $data['type'],
                'bodyLength' => strlen($body),
            ]);

            // Send typing indicator
            $this->wassengerClient->sendTypingState($data, $device);

            // Check for human assignment request
            if (preg_match('/^(human|person|help|stop)$/i', trim($body)) ||
                preg_match('/^human/i', trim($body))) {
                $this->assignChatToAgent($data, $device);
                return;
            }

            // Generate AI response
            $useAudio = $data['type'] === 'audio';
            $this->generateAndSendResponse($data, $device, $body, $useAudio);

        } catch (\Exception $e) {
            AppLogger::error('Failed to process message', [
                'error' => $e->getMessage(),
                'chatId' => $data['chat']['id'] ?? 'unknown',
            ]);
        }
    }

    /**
     * Extract message body based on type
     */
    private function extractMessageBody(array $data): string
    {
        $body = $data['body'] ?? '';

        // Handle audio messages - transcribe them
        if ($data['type'] === 'audio' && !empty($data['media']['id'])) {
            $body = $this->transcribeAudio($data);
        }

        // Handle other message types
        if (empty($body)) {
            switch ($data['type']) {
                case 'image':
                    $body = 'User sent an image';
                    break;
                case 'video':
                    $body = 'User sent a video';
                    break;
                case 'document':
                    $body = 'User sent a document';
                    break;
                case 'location':
                    $body = 'User sent a location';
                    break;
                case 'contacts':
                    $body = 'User sent contact information';
                    break;
                default:
                    $body = 'User sent a message';
            }
        }

        // Limit input length
        $maxLength = min($this->config['limits']['maxInputCharacters'], 10000);
        return trim(substr($body, 0, $maxLength));
    }

    /**
     * Transcribe audio message
     */
    private function transcribeAudio(array $data): string
    {
        try {
            if (empty($data['media']['id'])) {
                return '';
            }

            // Download audio file
            $audioContent = $this->wassengerClient->downloadMedia($data['media']['id']);
            if (!$audioContent) {
                return '';
            }

            // Save to temporary file
            $tempPath = $this->config['server']['tempPath'] ?? '.tmp';
            if (!is_dir($tempPath)) {
                mkdir($tempPath, 0755, true);
            }

            $tempFile = $tempPath . '/' . uniqid('audio_') . '.mp3';
            file_put_contents($tempFile, $audioContent);

            // Transcribe
            $transcription = $this->openaiClient->transcribeAudio($tempFile);

            // Clean up
            if (file_exists($tempFile)) {
                unlink($tempFile);
            }

            return $transcription ?? '';

        } catch (\Exception $e) {
            AppLogger::error('Failed to transcribe audio', ['error' => $e->getMessage()]);
            return '';
        }
    }

    /**
     * Generate and send AI response
     */
    private function generateAndSendResponse(array $data, array $device, string $body, bool $useAudio): void
    {
        if (empty($body)) {
            $this->sendMessage([
                'phone' => $data['fromNumber'],
                'message' => $this->config['unknownCommandMessage'],
                'device' => $device['id'],
            ]);
            return;
        }

        $chatId = $data['chat']['id'];

        // Get chat history
        $chatMessages = MemoryStore::getState($chatId);

        // Build conversation context
        $previousMessages = $this->buildConversationContext($chatMessages);

        $messages = [
            ['role' => 'system', 'content' => $this->config['botInstructions']],
            ...$previousMessages,
            ['role' => 'user', 'content' => $body],
        ];

        // Store user message
        $this->storeMessage($chatId, 'user', $body);

        // Get AI tools
        $tools = $this->functionHandler->getFunctionsForOpenAI();

        try {
            // Generate response with function calling support
            $response = $this->generateResponseWithFunctions($messages, $tools, $data, $device);

            if (empty($response)) {
                $response = $this->config['unknownCommandMessage'];
            }

            // Store assistant message
            $this->storeMessage($chatId, 'assistant', $response);

            // Send response
            $this->sendResponse($data, $device, $response, $useAudio);

            // Update chat metadata if needed
            $this->updateChatMetadata($data, $device);

        } catch (\Exception $e) {
            AppLogger::error('Failed to generate response', ['error' => $e->getMessage()]);
            $this->sendMessage([
                'phone' => $data['fromNumber'],
                'message' => $this->config['unknownCommandMessage'],
                'device' => $device['id'],
            ]);
        }
    }

    /**
     * Generate response with function calling support
     */
    private function generateResponseWithFunctions(array $messages, array $tools, array $data, array $device): string
    {
        $maxCalls = 5;
        $count = 0;

        while ($count < $maxCalls) {
            $count++;

            $response = $this->openaiClient->createChatCompletion($messages, $tools);
            $choice = $response['choices'][0] ?? null;

            if (!$choice) {
                break;
            }

            $message = $choice['message'];
            $messages[] = $message;

            // Check for function calls
            if (!empty($message['tool_calls'])) {
                foreach ($message['tool_calls'] as $toolCall) {
                    if ($toolCall['type'] === 'function') {
                        $functionName = $toolCall['function']['name'];
                        $arguments = json_decode($toolCall['function']['arguments'], true) ?? [];

                        // Execute function
                        $context = [
                            'data' => $data,
                            'device' => $device,
                            'messages' => $messages,
                        ];

                        $functionResult = $this->functionHandler->executeFunction($functionName, $arguments, $context);

                        // Add function result to conversation
                        $messages[] = [
                            'role' => 'tool',
                            'tool_call_id' => $toolCall['id'],
                            'content' => $functionResult,
                        ];
                    }
                }

                // Continue the conversation
                continue;
            }

            // Return final response
            return trim($message['content'] ?? '');
        }

        return '';
    }

    /**
     * Build conversation context from chat history
     */
    private function buildConversationContext(array $chatMessages): array
    {
        $messages = [];
        $limit = $this->config['limits']['chatHistoryLimit'];

        // Sort by timestamp and limit
        uasort($chatMessages, function ($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });

        $recentMessages = array_slice($chatMessages, 0, $limit, true);
        $recentMessages = array_reverse($recentMessages, true);

        foreach ($recentMessages as $msg) {
            if (!empty($msg['content'])) {
                $messages[] = [
                    'role' => $msg['role'],
                    'content' => $msg['content'],
                ];
            }
        }

        return $messages;
    }

    /**
     * Store message in chat history
     */
    private function storeMessage(string $chatId, string $role, string $content): void
    {
        $messages = MemoryStore::getState($chatId);
        $messageId = uniqid();

        $messages[$messageId] = [
            'role' => $role,
            'content' => $content,
            'date' => date('c'),
        ];

        MemoryStore::setState($chatId, $messages);
    }

    /**
     * Send response to user
     */
    private function sendResponse(array $data, array $device, string $response, bool $useAudio): void
    {
        $messageData = [
            'phone' => $data['fromNumber'],
            'device' => $device['id'],
        ];

        // Generate audio if requested and feature is enabled
        if ($useAudio && $this->config['features']['audioOutput']) {
            $audioContent = $this->openaiClient->generateSpeech(
                $response,
                $this->config['features']['voice'],
                $this->config['features']['voiceSpeed']
            );

            if ($audioContent) {
                // Save audio to temporary file and send
                $tempPath = $this->config['server']['tempPath'] ?? '.tmp';
                if (!is_dir($tempPath)) {
                    mkdir($tempPath, 0755, true);
                }

                $audioFile = $tempPath . '/' . uniqid('response_') . '.mp3';
                file_put_contents($audioFile, $audioContent);

                $messageData['media'] = $audioFile;
                $messageData['message'] = ''; // Audio only
            } else {
                $messageData['message'] = $response; // Fallback to text
            }
        } else {
            $messageData['message'] = $response;
        }

        $this->sendMessage($messageData);
    }

    /**
     * Update chat metadata after bot interaction
     */
    private function updateChatMetadata(array $data, array $device): void
    {
        try {
            // Set labels on bot chats
            if (!empty($this->config['setLabelsOnBotChats'])) {
                $this->wassengerClient->updateChatLabels($data, $device, $this->config['setLabelsOnBotChats']);
            }

            // Set metadata on bot chats
            if (!empty($this->config['setMetadataOnBotChats'])) {
                $metadata = [];
                foreach ($this->config['setMetadataOnBotChats'] as $item) {
                    $value = $item['value'] === 'datetime' ? date('c') : $item['value'];
                    $metadata[] = ['key' => $item['key'], 'value' => $value];
                }
                $this->wassengerClient->updateChatMetadata($data, $device, $metadata);
            }

        } catch (\Exception $e) {
            AppLogger::error('Failed to update chat metadata', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Get Wassenger client (for external access)
     */
    public function getWassengerClient(): WassengerClient
    {
        return $this->wassengerClient;
    }
}
