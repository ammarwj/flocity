<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\SubscriptionExpiredNotification;
use App\Notifications\SubscriptionExpiringNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;

/**
 * Kerangka email Flocity (`App\Support\FlocityMail`). Setiap test
 * MEMBANDINGKAN, tidak hanya meng-assert ada:
 *
 *  - keempat email vs tanda template markdown bawaan Laravel — "lolos
 *    render" saja hijau walau `toMailUsing` tidak pernah terpasang;
 *  - nama entitas berisi HTML vs bentuk ter-escape-nya — "nama tampil"
 *    saja hijau walau template memakai `{!! !!}`;
 *  - URL di HTML (`&amp;` sah di atribut) vs URL di teks polos (`&`
 *    mentah) — satu template yang di-escape merusak tautan reset.
 */
class FlocityMailTemplateTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, MailMessage> */
    private function allMails(): array
    {
        $user = User::factory()->create(['name' => 'Sinta Lado', 'email' => 'sinta@example.test']);
        $entity = Entity::factory()->create(['name' => 'Warung Uji']);
        $plan = Plan::factory()->create(['name' => 'Premium Uji']);

        return [
            'verify' => (new VerifyEmail)->toMail($user),
            'reset' => (new ResetPassword('token-uji'))->toMail($user),
            'expiring' => (new SubscriptionExpiringNotification($entity, $plan, now()->addDays(7)))->toMail($user),
            'expired' => (new SubscriptionExpiredNotification($entity, $plan, 3))->toMail($user),
        ];
    }

    private function text(MailMessage $mail): string
    {
        return view($mail->view['text'], $mail->viewData)->render();
    }

    public function test_every_mail_uses_the_flocity_frame_not_the_laravel_default(): void
    {
        // Pembanding: bentuk bawaan yang ditinggalkan masih bisa dibuat,
        // dan ia membawa penanda yang dicari di bawah. Kalau penanda ini
        // berhenti muncul di bawaan, test ini kehilangan giginya.
        $default = (string) (new MailMessage)->greeting('Hello!')->line('x')->action('Go', 'https://example.test')->render();
        $this->assertStringContainsString('Regards', $default);

        foreach ($this->allMails() as $name => $mail) {
            $html = (string) $mail->render();

            $this->assertSame('emails.message', $mail->view['html'], $name);
            $this->assertStringNotContainsString('Regards', $html, $name);
            $this->assertStringNotContainsString("If you're having trouble", $html, $name);
            $this->assertStringContainsString('Flobamora Technology', $html, $name);
            $this->assertStringContainsString('lang="id"', $html, $name);
            $this->assertStringContainsString('Flocity', $this->text($mail), $name);
        }
    }

    public function test_greeting_uses_first_name_and_falls_back_without_one(): void
    {
        $named = User::factory()->create(['name' => 'Sinta Lado']);
        $unnamed = User::factory()->create(['name' => '']);

        $this->assertStringContainsString('Halo Sinta,', (string) (new VerifyEmail)->toMail($named)->render());
        $this->assertStringContainsString('Halo,', (string) (new VerifyEmail)->toMail($unnamed)->render());
        $this->assertStringNotContainsString('Halo Lado', (string) (new VerifyEmail)->toMail($named)->render());
    }

    public function test_entity_name_with_html_is_escaped_in_html_part(): void
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->create(['name' => 'Premium Uji']);
        $evil = Entity::factory()->create(['name' => 'Toko <img src=x onerror=alert(1)>']);
        $plain = Entity::factory()->create(['name' => 'Toko Biasa']);

        $evilHtml = (string) (new SubscriptionExpiringNotification($evil, $plan, now()->addDays(7)))->toMail($user)->render();
        $plainHtml = (string) (new SubscriptionExpiringNotification($plain, $plan, now()->addDays(7)))->toMail($user)->render();

        $this->assertStringContainsString('Toko Biasa', $plainHtml);
        $this->assertStringContainsString('Toko &lt;img src=x onerror=alert(1)&gt;', $evilHtml);
        $this->assertStringNotContainsString('<img src=x', $evilHtml);
    }

    public function test_reset_url_is_escaped_in_html_attribute_but_raw_in_plain_text(): void
    {
        $user = User::factory()->create(['email' => 'sinta@example.test']);
        $mail = (new ResetPassword('token-uji'))->toMail($user);
        $raw = rtrim((string) config('app.frontend_url'), '/').'/atur-sandi?token=token-uji&email=sinta%40example.test';

        $this->assertStringContainsString(e($raw), (string) $mail->render());
        $this->assertStringContainsString($raw, $this->text($mail));
        $this->assertStringNotContainsString('&amp;', $this->text($mail));
    }

    public function test_reset_link_in_mail_matches_the_url_laravel_builds(): void
    {
        $user = User::factory()->create(['email' => 'sinta@example.test']);
        $notification = new ResetPassword('token-uji');

        // `resetUrl()` protected — dibaca lewat createUrlUsing yang sama.
        $built = (fn () => $this->resetUrl($user))->call($notification);

        $this->assertSame($built, $notification->toMail($user)->viewData['action']['url']);
    }

    public function test_dates_are_indonesian_even_when_app_locale_is_english(): void
    {
        app()->setLocale('en');
        $user = User::factory()->create();
        $entity = Entity::factory()->create();
        $plan = Plan::factory()->create();

        $html = (string) (new SubscriptionExpiringNotification($entity, $plan, now()->setDateTime(2027, 1, 15, 5, 0)))->toMail($user)->render();

        $this->assertStringContainsString('15 Januari 2027', $html);
        $this->assertStringNotContainsString('January', $html);
    }
}
