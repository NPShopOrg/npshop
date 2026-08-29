<?php

namespace App\Services\LdnRelay;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class RelayDockerService
{
    /**
     * Sobe um novo container do lan-play-server.
     */
    public function createContainer(string $roomId, int $port): ?string
    {
        if (!config('ldn-relay.relay_docker_enabled')) {
            Log::info("Mocking Docker container creation for room {$roomId} on port {$port}");
            return 'mock-container-' . uniqid();
        }

        $containerName = "npshop-relay-{$roomId}";
        $image = config('ldn-relay.relay_container_image');

        // docker run -d --name npshop-relay-ROOMID -p PORT:11451/udp -p PORT:11451/tcp htynkn/switch-lan-play-server
        $command = [
            'docker', 'run', '-d', '--rm',
            '--name', $containerName,
            '-p', "{$port}:11451/udp",
            '-p', "{$port}:11451/tcp",
            $image
        ];

        $process = new Process($command);
        $process->run();

        if (!$process->isSuccessful()) {
            Log::error("Failed to create relay container {$containerName}", [
                'error' => $process->getErrorOutput(),
            ]);
            return null;
        }

        $containerId = trim($process->getOutput());
        Log::info("Created relay container {$containerName} with ID {$containerId} on port {$port}");

        return $containerId;
    }

    /**
     * Destrói um container existente.
     */
    public function destroyContainer(string $containerName): bool
    {
        if (!config('ldn-relay.relay_docker_enabled')) {
            Log::info("Mocking Docker container destruction for {$containerName}");
            return true;
        }

        $process = new Process(['docker', 'rm', '-f', $containerName]);
        $process->run();

        if (!$process->isSuccessful()) {
            Log::error("Failed to destroy container {$containerName}", [
                'error' => $process->getErrorOutput()
            ]);
            return false;
        }

        Log::info("Destroyed relay container {$containerName}");
        return true;
    }
}
