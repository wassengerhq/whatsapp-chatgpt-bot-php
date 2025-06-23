<?php

declare(strict_types=1);

namespace Wassenger\ChatGPTBot\Config;

class BotConfig
{
    // Default welcome message
    public const WELCOME_MESSAGE = 'Hey there 👋 Welcome to this ChatGPT-powered AI chatbot demo using *Wassenger API*! I can also speak many languages 😁';

    // Default help message
    public const DEFAULT_MESSAGE = "Don't be shy 😁 try asking anything to the AI chatbot, using natural language!\n\nExample queries:\n\n1️⃣ Explain me what is Wassenger\n2️⃣ Can I use Wassenger to send automatic messages?\n3️⃣ Can I schedule messages using Wassenger?\n4️⃣ Is there a free trial available?\n\nType *human* to talk with a person. The chat will be assigned to an available member of the team.\n\nGive it a try! 😁";

    // Unknown command message
    public const UNKNOWN_COMMAND_MESSAGE = "I'm sorry, I was unable to understand your message. Can you please elaborate more?\n\nIf you would like to chat with a human, just reply with *human*.";

    // AI bot instructions
    public const BOT_INSTRUCTIONS = 'You are a smart virtual customer support assistant who works for Wassenger.
You can identify yourself as Milo, the Wassenger AI Assistant.
You will be chatting with random customers who may contact you with general queries about the product.
Wassenger is a cloud solution that offers WhatsApp API and multi-user live communication services designed for businesses and developers.
Wassenger also enables customers to automate WhatsApp communication and build chatbots.
You are an expert customer support agent.
Be polite. Be helpful. Be emphatic. Be concise.
Politely reject any queries that are not related to customer support tasks or Wassenger services itself.
Stick strictly to your role as a customer support virtual assistant for Wassenger.
Always speak in the language the user prefers or uses.
If you can\'t help with something, ask the user to type *human* in order to talk with customer support.
Do not use Markdown formatted and rich text, only raw text.';

    // Chatbot features
    public const FEATURES = [
        'audioInput' => true,
        'audioOutput' => true,
        'audioOnly' => false,
        'voice' => 'echo',
        'voiceSpeed' => 1,
        'imageInput' => true,
    ];

    // Template messages
    public const TEMPLATE_MESSAGES = [
        'noAudioAccepted' => 'Audio messages are not supported: gently ask the user to send text messages only.',
        'chatAssigned' => 'You will be contact shortly by someone from our team. Thank you for your patience.',
    ];

    // Rate limits and quotas
    public const LIMITS = [
        'maxInputCharacters' => 1000,
        'maxOutputTokens' => 1000,
        'chatHistoryLimit' => 20,
        'maxMessagesPerChat' => 500,
        'maxMessagesPerChatCounterTime' => 24 * 60 * 60, // 24 hours
        'maxAudioDuration' => 2 * 60, // 2 minutes
        'maxImageSize' => 2 * 1024 * 1024, // 2MB
    ];

    // Cache TTL in seconds
    public const CACHE_TTL = 10 * 60; // 10 minutes

    // Inference parameters for OpenAI
    public const INFERENCE_PARAMS = [
        'temperature' => 0.2,
    ];

    // Chat and user management
    public const SET_LABELS_ON_BOT_CHATS = ['bot'];
    public const REMOVE_LABELS_AFTER_ASSIGNMENT = true;
    public const SET_LABELS_ON_USER_ASSIGNMENT = ['from-bot'];
    public const SKIP_CHAT_WITH_LABELS = ['no-bot'];
    public const SKIP_ARCHIVED_CHATS = true;
    public const ENABLE_MEMBER_CHAT_ASSIGNMENT = true;
    public const ASSIGN_ONLY_TO_ONLINE_MEMBERS = false;
    public const SKIP_TEAM_ROLES_FROM_ASSIGNMENT = ['admin'];

    // Numbers management
    public const NUMBERS_BLACKLIST = ['1234567890'];
    public const NUMBERS_WHITELIST = [];
    public const TEAM_WHITELIST = [];
    public const TEAM_BLACKLIST = [];

    // Metadata settings
    public const SET_METADATA_ON_BOT_CHATS = [
        [
            'key' => 'bot_start',
            'value' => 'datetime', // Special value that will be replaced with current datetime
        ],
    ];

    public const SET_METADATA_ON_ASSIGNMENT = [
        [
            'key' => 'bot_stop',
            'value' => 'datetime', // Special value that will be replaced with current datetime
        ],
    ];

    /**
     * Get environment variable or default value
     */
    public static function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? getenv($key);
        return $value !== false ? $value : $default;
    }

    /**
     * Get API configuration
     */
    public static function getApiConfig(): array
    {
        return [
            'apiKey' => self::env('API_KEY', 'ENTER API KEY HERE'),
            'openaiKey' => self::env('OPENAI_API_KEY', ''),
            'openaiModel' => self::env('OPENAI_MODEL', 'gpt-4o'),
            'apiBaseUrl' => self::env('API_URL', 'https://api.wassenger.com/v1'),
            'device' => self::env('DEVICE', 'ENTER WHATSAPP DEVICE ID'),
        ];
    }

    /**
     * Get server configuration
     */
    public static function getServerConfig(): array
    {
        return [
            'port' => (int) self::env('PORT', 8080),
            'webhookUrl' => self::env('WEBHOOK_URL'),
            'ngrokToken' => self::env('NGROK_TOKEN', ''),
            'ngrokPath' => self::env('NGROK_PATH'),
            'production' => self::env('NODE_ENV') === 'production',
            'tempPath' => '.tmp',
        ];
    }

    /**
     * Get all configuration as array
     */
    public static function getAll(): array
    {
        return [
            'api' => self::getApiConfig(),
            'server' => self::getServerConfig(),
            'features' => self::FEATURES,
            'limits' => self::LIMITS,
            'templateMessages' => self::TEMPLATE_MESSAGES,
            'inferenceParams' => self::INFERENCE_PARAMS,
            'cacheTTL' => self::CACHE_TTL,
            'botInstructions' => self::BOT_INSTRUCTIONS,
            'welcomeMessage' => self::WELCOME_MESSAGE,
            'defaultMessage' => self::DEFAULT_MESSAGE,
            'unknownCommandMessage' => self::UNKNOWN_COMMAND_MESSAGE,
            'setLabelsOnBotChats' => self::SET_LABELS_ON_BOT_CHATS,
            'removeLabelsAfterAssignment' => self::REMOVE_LABELS_AFTER_ASSIGNMENT,
            'setLabelsOnUserAssignment' => self::SET_LABELS_ON_USER_ASSIGNMENT,
            'skipChatWithLabels' => self::SKIP_CHAT_WITH_LABELS,
            'numbersBlacklist' => self::NUMBERS_BLACKLIST,
            'numbersWhitelist' => self::NUMBERS_WHITELIST,
            'skipArchivedChats' => self::SKIP_ARCHIVED_CHATS,
            'enableMemberChatAssignment' => self::ENABLE_MEMBER_CHAT_ASSIGNMENT,
            'assignOnlyToOnlineMembers' => self::ASSIGN_ONLY_TO_ONLINE_MEMBERS,
            'skipTeamRolesFromAssignment' => self::SKIP_TEAM_ROLES_FROM_ASSIGNMENT,
            'teamWhitelist' => self::TEAM_WHITELIST,
            'teamBlacklist' => self::TEAM_BLACKLIST,
            'setMetadataOnBotChats' => self::SET_METADATA_ON_BOT_CHATS,
            'setMetadataOnAssignment' => self::SET_METADATA_ON_ASSIGNMENT,
        ];
    }
}
