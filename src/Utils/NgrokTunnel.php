<?php

declare(strict_types=1);

namespace Wassenger\ChatGPTBot\Utils;

use Wassenger\ChatGPTBot\Utils\AppLogger;

class NgrokTunnel
{
    private string $authToken;
    private ?string $tunnelUrl = null;

    public function __construct(string $authToken)
    {
        $this->authToken = $authToken;
    }

    /**
     * Create Ngrok tunnel
     */
    public function create(int $port, ?string $path = null): string
    {
        $retries = 3;

        // Try to upgrade config first
        try {
            $this->upgradeConfig();
        } catch (\Exception $e) {
            AppLogger::warning('Failed to upgrade Ngrok config', ['error' => $e->getMessage()]);
        }

        while ($retries > 0) {
            $retries--;

            try {
                $this->killExistingTunnels();
                sleep(1); // Small delay

                $tunnel = $this->startTunnel($port, $path);
                AppLogger::info('Ngrok tunnel created', ['url' => $tunnel]);

                $this->tunnelUrl = $tunnel;
                return $tunnel;

            } catch (\Exception $e) {
                AppLogger::error('Failed to create Ngrok tunnel', [
                    'error' => $e->getMessage(),
                    'retries_left' => $retries,
                ]);

                $this->killExistingTunnels();

                if ($retries > 0) {
                    sleep(1);
                }
            }
        }

        throw new \Exception('Failed to create Ngrok tunnel after multiple retries');
    }

    /**
     * Kill existing tunnels
     */
    public function kill(): void
    {
        try {
            $this->killExistingTunnels();
            $this->tunnelUrl = null;
            AppLogger::info('Ngrok tunnels killed');
        } catch (\Exception $e) {
            AppLogger::error('Failed to kill Ngrok tunnels', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Get current tunnel URL
     */
    public function getTunnelUrl(): ?string
    {
        return $this->tunnelUrl;
    }

    /**
     * Check if Ngrok is available
     */
    public static function isAvailable(): bool
    {
        $output = [];
        $returnCode = 0;

        exec('which ngrok 2>/dev/null', $output, $returnCode);

        return $returnCode === 0 && !empty($output);
    }

    /**
     * Upgrade Ngrok config
     */
    private function upgradeConfig(): void
    {
        $command = 'ngrok config upgrade --relocate=false 2>&1';
        exec($command, $output, $returnCode);

        if ($returnCode !== 0) {
            throw new \Exception('Failed to upgrade Ngrok config: ' . implode(' ', $output));
        }
    }

    /**
     * Start Ngrok tunnel
     */
    private function startTunnel(int $port, ?string $path = null): string
    {
        if (!self::isAvailable()) {
            throw new \Exception('Ngrok is not installed or not available in PATH');
        }

        // Set auth token
        $authCommand = "ngrok config add-authtoken {$this->authToken} 2>&1";
        exec($authCommand, $authOutput, $authReturnCode);

        if ($authReturnCode !== 0) {
            throw new \Exception('Failed to set Ngrok auth token: ' . implode(' ', $authOutput));
        }

        // Start tunnel in background
        $command = "ngrok http {$port} --log=stdout";
        if ($path) {
            $command .= " --host-header=rewrite --bind-tls=true";
        }

        $command .= " > /tmp/ngrok.log 2>&1 &";

        exec($command);

        // Wait for tunnel to be ready and get URL
        $maxWait = 10; // 10 seconds
        $waited = 0;

        while ($waited < $maxWait) {
            sleep(1);
            $waited++;

            $tunnelUrl = $this->getTunnelUrlFromApi();
            if ($tunnelUrl) {
                return $tunnelUrl;
            }
        }

        throw new \Exception('Ngrok tunnel did not start within expected time');
    }

    /**
     * Get tunnel URL from Ngrok API
     */
    private function getTunnelUrlFromApi(): ?string
    {
        try {
            // Try to get tunnel info from Ngrok local API
            $context = stream_context_create([
                'http' => [
                    'timeout' => 2,
                    'method' => 'GET',
                ],
            ]);

            $response = @file_get_contents('http://127.0.0.1:4040/api/tunnels', false, $context);

            if ($response === false) {
                return null;
            }

            $data = json_decode($response, true);

            if (isset($data['tunnels']) && !empty($data['tunnels'])) {
                foreach ($data['tunnels'] as $tunnel) {
                    if (isset($tunnel['public_url']) && str_starts_with($tunnel['public_url'], 'https://')) {
                        return $tunnel['public_url'];
                    }
                }
            }

            return null;

        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Kill existing Ngrok processes
     */
    private function killExistingTunnels(): void
    {
        // Kill any existing ngrok processes
        exec('pkill -f ngrok 2>/dev/null');
        sleep(1); // Give processes time to terminate
    }

    /**
     * Register shutdown handler to clean up tunnels
     */
    public static function registerShutdownHandler(): void
    {
        register_shutdown_function(function () {
            exec('pkill -f ngrok 2>/dev/null');
        });
    }
}
