<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Entity;
use App\Models\EntityMember;
use App\Models\EntityRole;
use App\Models\User;
use App\Notifications\EntityInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Undangan pengelola lewat email (keputusan user 2026-12-23). Satu tempat
 * yang menerbitkan, membaca, dan menuntaskan tautan undangan.
 *
 *   invite()           owner mengundang email; akun dibuat kalau belum ada
 *   findByToken()      tautan masih berlaku? (dibaca halaman /undangan)
 *   completeNewAccount() akun hasil undangan: buat kata sandi + terima
 *   acceptByToken()    akun lama yang sudah masuk: terima lewat tautan
 *
 * Token mentah hanya ada di email. Database menyimpan SHA-256-nya, jadi
 * bocornya tabel tidak membuat tautan bisa dipakai. Tautan sekali pakai:
 * hash dikosongkan saat diterima. Undangan tetap `entity_members` dengan
 * `accepted_at` NULL, jadi seluruh aturan "undangan bukan keanggotaan"
 * yang sudah ada (`PendingInvitationAccessTest`) berlaku tanpa perubahan.
 */
class EntityInvitationService
{
    public function invite(Entity $entity, User $inviter, string $email, ?string $name, ?string $ipHash): EntityMember
    {
        $email = Str::lower(trim($email));

        [$member, $token] = DB::transaction(function () use ($entity, $inviter, $email, $name, $ipHash) {
            $user = User::where('email', $email)->first();
            $created = false;

            if (! $user) {
                $user = $this->createInvitedUser($email, $name);
                $created = true;
            }

            $existing = $entity->entityMembers()->where('user_id', $user->id)->lockForUpdate()->first();

            if ($existing && $existing->accepted_at !== null) {
                throw ValidationException::withMessages([
                    'email' => 'Pengguna ini sudah menjadi pengelola entitas ini.',
                ]);
            }

            // Undangan tertunda yang sama diundang lagi: terbitkan tautan
            // baru (yang lama mati), bukan 422. Ini jalan "kirim ulang".
            $member = $existing ?? EntityMember::create([
                'entity_id' => $entity->id,
                'user_id' => $user->id,
                'entity_role_id' => EntityRole::where('slug', 'operator')->firstOrFail()->id,
                'invited_by' => $inviter->id,
                'accepted_at' => null,
            ]);

            $token = Str::random(64);
            $member->forceFill([
                'invitation_token_hash' => hash('sha256', $token),
                'invitation_expires_at' => now()->addDays(max(1, (int) config('invitations.ttl_days'))),
            ])->save();

            AuditLog::record(
                actorId: $inviter->id,
                actorType: 'user',
                action: $existing ? 'entity.member.reinvited' : 'entity.member.invited',
                subjectType: 'entity_member',
                subjectId: $member->id,
                changes: ['entity_id' => $entity->id, 'user_id' => $user->id, 'account_created' => $created],
                ipHash: $ipHash,
            );

            return [$member, $token];
        });

        $member->user->notify(new EntityInvitationNotification(
            entity: $entity,
            inviterName: $inviter->name,
            token: $token,
            needsPassword: (bool) $member->user->must_change_password,
        ));

        return $member;
    }

    /**
     * Undangan tertunda yang masih berlaku untuk token ini, atau null.
     * Kedaluwarsa, sudah dipakai, token salah, dan entitas terhapus semuanya
     * null: halaman tidak perlu (dan tidak boleh) membedakannya.
     */
    public function findByToken(string $token, bool $lock = false): ?EntityMember
    {
        if (strlen($token) !== 64) {
            return null;
        }

        $query = EntityMember::query()
            ->where('invitation_token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')
            ->where('invitation_expires_at', '>', now())
            ->whereHas('entity');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    /**
     * Akun yang dibuat dari undangan (masih `must_change_password`): kata
     * sandi baru + email terverifikasi (tautan di emailnya baru saja
     * dibuka) + undangan diterima. Akun lama TIDAK lewat sini: mengganti
     * kata sandi akun yang sudah dipakai hanya karena memegang tautan
     * berarti mengambil alih akun lewat kotak surat.
     */
    public function completeNewAccount(string $token, string $password, ?string $ipHash): EntityMember
    {
        return DB::transaction(function () use ($token, $password, $ipHash) {
            $member = $this->findByToken($token, lock: true) ?? abort(404, 'Tautan undangan tidak berlaku.');
            $user = $member->user;

            if (! $user->must_change_password) {
                abort(409, 'Akun ini sudah punya kata sandi. Masuk dulu untuk menerima undangan.');
            }

            $user->forceFill([
                'password_hash' => $password,
                'must_change_password' => false,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'remember_token' => Str::random(60),
            ])->save();
            $user->increment('password_version');

            AuditLog::record(
                actorId: $user->id,
                actorType: 'user',
                action: 'auth.initial_password_set',
                subjectType: 'users',
                subjectId: $user->id,
                ipHash: $ipHash,
            );

            $this->accept($member, $user, $ipHash);

            return $member;
        });
    }

    /** Akun lama yang sudah masuk menerima lewat tautan. Milik orang lain: 404. */
    public function acceptByToken(string $token, User $actor, ?string $ipHash): EntityMember
    {
        return DB::transaction(function () use ($token, $actor, $ipHash) {
            $member = $this->findByToken($token, lock: true);

            if (! $member || $member->user_id !== $actor->id) {
                abort(404, 'Tautan undangan tidak berlaku untuk akun ini.');
            }

            $this->accept($member, $actor, $ipHash);

            return $member;
        });
    }

    /**
     * Satu-satunya penulis `accepted_at` lewat undangan, dipakai juga oleh
     * tombol "Terima" di dashboard (`InvitationController::accept`).
     */
    public function accept(EntityMember $member, User $actor, ?string $ipHash): void
    {
        $member->forceFill([
            'accepted_at' => now(),
            'invitation_token_hash' => null,
            'invitation_expires_at' => null,
        ])->save();

        AuditLog::record(
            actorId: $actor->id,
            actorType: 'user',
            action: 'entity.member.accepted',
            subjectType: 'entity_member',
            subjectId: $member->id,
            changes: ['entity_id' => $member->entity_id, 'user_id' => $member->user_id],
            ipHash: $ipHash,
        );
    }

    private function createInvitedUser(string $email, ?string $name): User
    {
        $default = config('invitations.default_password');
        $usesDefault = is_string($default) && $default !== '';

        $user = new User;
        $user->forceFill([
            'name' => $name !== null && trim($name) !== '' ? trim($name) : Str::before($email, '@'),
            'email' => $email,
            // Tanpa nilai di env: kata sandi acak yang tidak diketahui
            // siapa pun. Flag tetap hidup, jadi tautan di email tetap jalan.
            'password_hash' => $usesDefault ? $default : Str::random(40),
            'must_change_password' => true,
            'status' => 'active',
        ])->save();

        return $user;
    }
}
