<?php

declare(strict_types=1);

namespace Wassenger\ChatGPTBot\Bot;

use Wassenger\ChatGPTBot\Utils\AppLogger;

class FunctionHandler
{
    private array $functions;

    public function __construct()
    {
        $this->functions = $this->initializeFunctions();
    }

    /**
     * Get available functions for OpenAI
     */
    public function getFunctionsForOpenAI(): array
    {
        $tools = [];

        foreach ($this->functions as $function) {
            $tools[] = [
                'type' => 'function',
                'function' => [
                    'name' => $function['name'],
                    'description' => $function['description'],
                    'parameters' => $function['parameters'] ?? ['type' => 'object', 'properties' => []],
                    'strict' => $function['strict'] ?? false,
                ],
            ];
        }

        return $tools;
    }

    /**
     * Execute a function call
     */
    public function executeFunction(string $functionName, array $parameters, array $context = []): string
    {
        if (!isset($this->functions[$functionName])) {
            AppLogger::error("Function not found: {$functionName}");
            return "Function '{$functionName}' not found.";
        }

        $function = $this->functions[$functionName];

        try {
            AppLogger::debug("Executing function: {$functionName}", ['parameters' => $parameters]);

            $result = $function['run']($parameters, $context);

            AppLogger::debug("Function executed successfully: {$functionName}", ['result_length' => strlen($result)]);

            return $result;

        } catch (\Exception $e) {
            AppLogger::error("Function execution failed: {$functionName}", [
                'error' => $e->getMessage(),
                'parameters' => $parameters,
            ]);
            return "Error executing function '{$functionName}': " . $e->getMessage();
        }
    }

    /**
     * Initialize available functions
     */
    private function initializeFunctions(): array
    {
        return [
            'getPlanPrices' => [
                'name' => 'getPlanPrices',
                'description' => 'Get available plans and prices information available in Wassenger',
                'parameters' => ['type' => 'object', 'properties' => []],
                'run' => function (array $parameters, array $context): string {
                    return $this->getPlanPrices($parameters, $context);
                },
            ],

            'loadUserInformation' => [
                'name' => 'loadUserInformation',
                'description' => 'Find user name and email from the CRM',
                'parameters' => ['type' => 'object', 'properties' => []],
                'run' => function (array $parameters, array $context): string {
                    return $this->loadUserInformation($parameters, $context);
                },
            ],

            'verifyMeetingAvailability' => [
                'name' => 'verifyMeetingAvailability',
                'description' => 'Verify if a given date and time is available for a meeting before booking it',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => [
                            'type' => 'string',
                            'format' => 'date-time',
                            'description' => 'Date of the meeting',
                        ],
                    ],
                    'required' => ['date'],
                ],
                'run' => function (array $parameters, array $context): string {
                    return $this->verifyMeetingAvailability($parameters, $context);
                },
            ],

            'bookSalesMeeting' => [
                'name' => 'bookSalesMeeting',
                'description' => 'Book a sales or demo meeting with the customer on a specific date and time',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => [
                            'type' => 'string',
                            'format' => 'date-time',
                            'description' => 'Date of the meeting',
                        ],
                    ],
                    'required' => ['date'],
                ],
                'run' => function (array $parameters, array $context): string {
                    return $this->bookSalesMeeting($parameters, $context);
                },
            ],

            'currentDateAndTime' => [
                'name' => 'currentDateAndTime',
                'description' => 'What is the current date and time',
                'parameters' => ['type' => 'object', 'properties' => []],
                'run' => function (array $parameters, array $context): string {
                    return $this->currentDateAndTime($parameters, $context);
                },
            ],
        ];
    }

    /**
     * Get plan prices information
     */
    private function getPlanPrices(array $parameters, array $context): string
    {
        return implode("\n", [
            '*Send & Receive messages + API + Webhooks + Team Chat + Campaigns + CRM + Analytics*',
            '',
            '- Platform Professional: 30,000 messages + unlimited inbound messages + 10 campaigns / month',
            '- Platform Business: 60,000 messages + unlimited inbound messages + 20 campaigns / month',
            '- Platform Enterprise: unlimited messages + 30 campaigns',
            '',
            'Each plan is limited to one WhatsApp number. You can purchase multiple plans if you have multiple numbers.',
            '',
            '*Find more information about the different plan prices and features here:*',
            'https://wassenger.com/#pricing',
        ]);
    }

    /**
     * Load user information from CRM
     */
    private function loadUserInformation(array $parameters, array $context): string
    {
        // You can implement actual CRM integration here
        // For now, return a placeholder message
        return 'I am sorry, I am not able to access the CRM at the moment. Please try again later.';
    }

    /**
     * Verify meeting availability
     */
    private function verifyMeetingAvailability(array $parameters, array $context): string
    {
        AppLogger::debug('verifyMeetingAvailability call parameters', $parameters);

        try {
            $date = new \DateTime($parameters['date']);

            // Check if it's weekend
            if ($date->format('N') > 5) {
                return 'Not available on weekends';
            }

            // Check business hours (9 AM to 5 PM)
            $hour = (int) $date->format('H');
            if ($hour < 9 || $hour > 17) {
                return 'Not available outside business hours: 9 am to 5 pm';
            }

            return 'Available';

        } catch (\Exception $e) {
            return 'Invalid date format provided';
        }
    }

    /**
     * Book a sales meeting
     */
    private function bookSalesMeeting(array $parameters, array $context): string
    {
        AppLogger::debug('bookSalesMeeting call parameters', $parameters);

        // You can implement actual booking logic here
        // For example, integrate with calendar APIs, CRM systems, etc.

        return 'Meeting booked successfully. You will receive a confirmation email shortly.';
    }

    /**
     * Get current date and time
     */
    private function currentDateAndTime(array $parameters, array $context): string
    {
        return date('Y-m-d H:i:s T');
    }
}
