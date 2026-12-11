<?php

namespace Tests\Feature;

use App\Support\TestingDatabase;
use Illuminate\Cache\ArrayStore;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Queue\SyncQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class TestingSafetyTest extends TestCase
{
    public function test_effective_testing_services_remain_isolated_from_inherited_environment(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('test-postgres', config('database.connections.pgsql.host'));
        $this->assertSame('estuflow_test', config('database.connections.pgsql.database'));
        $this->assertSame('estuflow_test', config('database.connections.pgsql.username'));
        $this->assertSame('estuflow_test', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('cache.default'));
        $this->assertInstanceOf(ArrayStore::class, Cache::store()->getStore());
        $this->assertSame('sync', config('queue.default'));
        $this->assertInstanceOf(SyncQueue::class, Queue::connection());
        $this->assertSame('array', config('mail.default'));
        $this->assertInstanceOf(ArrayTransport::class, Mail::mailer()->getSymfonyTransport());
    }

    public function test_reset_guard_rejects_a_development_database(): void
    {
        config(['database.connections.pgsql.database' => 'estuflow']);
        $this->expectException(RuntimeException::class);
        TestingDatabase::assertSafe();
    }

    public function test_reset_guard_rejects_a_development_host(): void
    {
        config(['database.connections.pgsql.host' => 'postgres']);
        $this->expectException(RuntimeException::class);
        TestingDatabase::assertSafe();
    }

    public function test_reset_guard_rejects_non_testing_environment(): void
    {
        app()->instance('env', 'local');
        $this->expectException(RuntimeException::class);
        TestingDatabase::assertSafe();
    }
}
