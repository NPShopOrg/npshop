<?php

namespace Tests\Feature;

use App\Models\SysmoduleInstallJob;
use App\Services\SysmoduleInstallStateMachine;
use PHPUnit\Framework\TestCase;

class SysmoduleInstallStateMachineTest extends TestCase
{
    public function test_allows_valid_install_transitions(): void
    {
        $machine = new SysmoduleInstallStateMachine();

        $queuedToRunning = $machine->transition(
            SysmoduleInstallJob::STATUS_QUEUED,
            SysmoduleInstallJob::STATUS_RUNNING,
            'download'
        );
        $this->assertTrue($queuedToRunning['allowed']);

        $runningToDownloaded = $machine->transition(
            SysmoduleInstallJob::STATUS_RUNNING,
            SysmoduleInstallJob::STATUS_DOWNLOADED,
            'stage_ready'
        );
        $this->assertTrue($runningToDownloaded['allowed']);

        $downloadedToInstalled = $machine->transition(
            SysmoduleInstallJob::STATUS_DOWNLOADED,
            SysmoduleInstallJob::STATUS_INSTALLED,
            'installed'
        );
        $this->assertTrue($downloadedToInstalled['allowed']);
    }

    public function test_rejects_invalid_regressive_transitions(): void
    {
        $machine = new SysmoduleInstallStateMachine();

        $result = $machine->transition(
            SysmoduleInstallJob::STATUS_DOWNLOADED,
            SysmoduleInstallJob::STATUS_RUNNING,
            'download'
        );

        $this->assertFalse($result['allowed']);
        $this->assertSame('invalid_transition', $result['error']);
    }
}
