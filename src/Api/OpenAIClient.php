<?php

declare(strict_types=1);

namespace Wassenger\ChatGPTBot\Api;

use OpenAI;
use Wassenger\ChatGPTBot\Utils\AppLogger;
use Wassenger\ChatGPTBot\Config\BotConfig;

class OpenAIClient
{
    private OpenAI\Client $client;
    private string $model;

    public function __construct(string $apiKey, string $model = 'gpt-4o')
    {
        $this->client = OpenAI::client($apiKey);
        $this->model = $model;
    }

    /**
     * Generate chat completion
     */
    public function createChatCompletion(array $messages, array $tools = [], array $params = []): array
    {
        $defaultParams = BotConfig::INFERENCE_PARAMS;
        $requestParams = array_merge($defaultParams, $params, [
            'model' => $this->model,
            'messages' => $messages,
            'max_tokens' => BotConfig::LIMITS['maxOutputTokens'],
        ]);

        if (!empty($tools)) {
            $requestParams['tools'] = $tools;
            $requestParams['tool_choice'] = 'auto';
        }

        try {
            AppLogger::debug('Creating chat completion', [
                'model' => $this->model,
                'messages_count' => count($messages),
                'tools_count' => count($tools),
            ]);

            $response = $this->client->chat()->create($requestParams);
            
            AppLogger::debug('Chat completion created', [
                'usage' => $response->usage->toArray(),
                'finish_reason' => $response->choices[0]->finishReason,
            ]);

            return $response->toArray();
            
        } catch (\Exception $e) {
            AppLogger::error('Failed to create chat completion', [
                'error' => $e->getMessage(),
                'model' => $this->model,
            ]);
            throw $e;
        }
    }

    /**
     * Transcribe audio file
     */
    public function transcribeAudio(string $audioFilePath): ?string
    {
        try {
            AppLogger::debug('Transcribing audio', ['file' => $audioFilePath]);
            
            $response = $this->client->audio()->transcriptions()->create([
                'model' => 'whisper-1',
                'file' => fopen($audioFilePath, 'r'),
                'response_format' => 'text',
            ]);

            $transcription = trim($response->text);
            AppLogger::debug('Audio transcribed successfully', ['length' => strlen($transcription)]);
            
            return $transcription ?: null;
            
        } catch (\Exception $e) {
            AppLogger::error('Failed to transcribe audio', [
                'error' => $e->getMessage(),
                'file' => $audioFilePath,
            ]);
            return null;
        }
    }

    /**
     * Generate speech from text
     */
    public function generateSpeech(string $text, string $voice = 'echo', float $speed = 1.0): ?string
    {
        try {
            AppLogger::debug('Generating speech', [
                'text_length' => strlen($text),
                'voice' => $voice,
                'speed' => $speed,
            ]);
            
            $response = $this->client->audio()->speech()->create([
                'model' => 'tts-1',
                'input' => $text,
                'voice' => $voice,
                'speed' => $speed,
                'response_format' => 'mp3',
            ]);

            $audioContent = $response;
            AppLogger::debug('Speech generated successfully', ['size' => strlen($audioContent)]);
            
            return $audioContent;
            
        } catch (\Exception $e) {
            AppLogger::error('Failed to generate speech', [
                'error' => $e->getMessage(),
                'text_length' => strlen($text),
            ]);
            return null;
        }
    }

    /**
     * Analyze image
     */
    public function analyzeImage(string $imageUrl, string $prompt = 'Describe this image'): ?string
    {
        try {
            AppLogger::debug('Analyzing image', ['url' => $imageUrl]);
            
            $response = $this->client->chat()->create([
                'model' => 'gpt-4o',
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => $prompt,
                            ],
                            [
                                'type' => 'image_url',
                                'image_url' => [
                                    'url' => $imageUrl,
                                ],
                            ],
                        ],
                    ],
                ],
                'max_tokens' => 300,
            ]);

            $description = trim($response->choices[0]->message->content);
            AppLogger::debug('Image analyzed successfully', ['description_length' => strlen($description)]);
            
            return $description ?: null;
            
        } catch (\Exception $e) {
            AppLogger::error('Failed to analyze image', [
                'error' => $e->getMessage(),
                'url' => $imageUrl,
            ]);
            return null;
        }
    }
}
