<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\EntityForm;
use App\Models\FormSubmission;
use App\Models\User;
use App\Notifications\FormSubmissionReceivedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Concerns\BuildsFormFixtures;
use Tests\TestCase;

class FormSubmissionNotificationTest extends TestCase
{
    use BuildsFormFixtures;
    use RefreshDatabase;

    private Entity $entity;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
        $this->freezeSecond();
        $this->entity = $this->makeEntity();
        $this->givePlan($this->entity);
        $this->owner = $this->memberOf($this->entity, 'owner');
    }

    private function send(EntityForm $form): void
    {
        $this->postJson("/api/entities/{$this->entity->slug}/forms/{$form->slug}/submissions", [
            'data' => $this->validAnswers($form, 'Siti Rahasia'),
        ])->assertCreated();
    }

    private function sent(): int
    {
        return Notification::sent($this->owner, FormSubmissionReceivedNotification::class)->count();
    }

    public function test_only_the_owner_is_told_and_a_rejected_submission_tells_nobody(): void
    {
        Notification::fake();
        $form = $this->makeForm($this->entity);
        $operator = $this->memberOf($this->entity, 'operator', grants: ['entity.forms.submissions.view']);
        $other = $this->memberOf($this->makeEntity(), 'owner');

        $this->postJson("/api/entities/{$this->entity->slug}/forms/{$form->slug}/submissions", ['data' => []])->assertUnprocessable();
        Notification::assertNothingSent();

        $this->send($form);
        Notification::assertSentToTimes($this->owner, FormSubmissionReceivedNotification::class, 1);
        Notification::assertNotSentTo([$operator, $other], FormSubmissionReceivedNotification::class);
    }

    public function test_the_email_links_to_the_dashboard_and_carries_no_sender_data(): void
    {
        $form = $this->makeForm($this->entity, 'Pesanan');
        $this->send($form);

        $mail = (new FormSubmissionReceivedNotification($this->entity, $form))->toMail($this->owner);
        $html = (string) $mail->render();

        $this->assertStringContainsString("/dashboard/entitas/{$this->entity->ulid}/formulir/{$form->ulid}/kiriman", $html);
        $this->assertStringContainsString('Pesanan', $html);
        foreach (['Siti Rahasia', 'warga@example.test'] as $private) {
            $this->assertStringContainsString($private, json_encode(FormSubmission::sole()->data));
            $this->assertStringNotContainsString($private, $html.$mail->subject);
        }
    }

    public function test_a_burst_becomes_one_immediate_and_one_delayed_email_per_form(): void
    {
        Config::set('forms.notify_window_minutes', 10);
        Notification::fake();
        $form = $this->makeForm($this->entity);
        $second = $this->makeForm($this->entity, 'Pesanan');

        for ($i = 0; $i < 3; $i++) {
            $this->send($form);
        }
        $all = Notification::sent($this->owner, FormSubmissionReceivedNotification::class)->values();
        $this->assertCount(2, $all);
        $this->assertNull($all[0]->delay);
        $this->assertTrue(now()->addMinutes(10)->equalTo($all[1]->delay));

        // Formulir lain punya jendelanya sendiri.
        $this->send($second);
        $this->assertSame(3, $this->sent());

        // Angkanya dari config: sesudah 10 menit jendela baru terbuka.
        $this->travel(11)->minutes();
        $this->send($form);
        $this->assertSame(4, $this->sent());
    }

    public function test_a_failing_notification_never_loses_the_submission(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new RuntimeException('antrean mati'));

        $this->send($this->makeForm($this->entity));

        $this->assertSame(1, FormSubmission::count());
    }
}
