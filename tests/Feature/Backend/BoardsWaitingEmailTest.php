<?php

namespace Tests\Feature\Backend;

use App\Mail\BoardsWaiting;
use App\Models\BattlenetPublishedBoard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\FeatureTestCase;
use Tests\Support\SimulatesCloudTasks;

/** The daily email about dashboard boards to look at */
class BoardsWaitingEmailTest extends FeatureTestCase
{
    use SimulatesCloudTasks;

    private const URL = '/api/v1/internal/boards/waiting';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCloudTasks();
        config(['mail.admin_address' => 'admin@heroesprofile.test']);
        Mail::fake();
        Cache::store('database')->forget('boards_waiting_emailed_on');
    }

    protected function tearDown(): void
    {
        Cache::store('database')->forget('boards_waiting_emailed_on');
        BattlenetPublishedBoard::where('battlenet_accounts_id', 900074)->delete();
        parent::tearDown();
    }

    public function test_one_email_a_day_only_when_something_waits(): void
    {
        $this->postJson(self::URL)->assertForbidden();
        $this->postJson(self::URL, [], $this->taskHeaders())->assertOk()->assertJson(['sent' => false]);

        BattlenetPublishedBoard::create(['board_id' => 900074, 'battlenet_accounts_id' => 900074, 'waiting_at' => now(), 'waiting' => ['name' => '<b>Mine</b>']]);
        $this->postJson(self::URL, [], $this->taskHeaders())->assertOk()->assertJson(['sent' => true]);
        $this->postJson(self::URL, [], $this->taskHeaders())->assertOk()->assertJson(['sent' => false]);

        Mail::assertSent(BoardsWaiting::class, 1);
        Mail::assertSent(BoardsWaiting::class, fn ($mail) => $mail->hasTo('admin@heroesprofile.test') && str_contains($mail->render(), '&lt;b&gt;Mine'));
    }
}
