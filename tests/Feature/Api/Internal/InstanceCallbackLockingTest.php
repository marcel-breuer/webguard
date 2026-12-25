<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Internal;

use App\Services\InstanceCallbackIdempotencyService;
use Illuminate\Database\Query\Grammars\MariaDbGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InstanceCallbackLockingTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_delivery_takes_no_locking_read(): void
    {
        // SQLite drops lock clauses; the MariaDB grammar keeps them visible.
        DB::connection()->setQueryGrammar(new MariaDbGrammar(DB::connection()));
        $request = Request::create('/api/instances/monitoring-responses', 'POST', ['status' => 'up']);
        $request->headers->set('Idempotency-Key', '7b0a1c2e-3f4d-4a5b-8c6d-9e0f1a2b3c4d');
        $request->attributes->set('authenticated_instance_code', 'de-1');
        DB::enableQueryLog();

        resolve(InstanceCallbackIdempotencyService::class)->execute($request, 'monitoring-responses', static fn (): JsonResponse => response()->json(['message' => 'stored']));

        $this->assertStringNotContainsStringIgnoringCase('for update', implode("\n", array_column(DB::getQueryLog(), 'query')));
        $this->assertDatabaseCount('instance_callback_idempotencies', 1);
    }
}
