<?php

namespace App\Livewire;

use Livewire\Component;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Spatie\Permission\Models\Role;

class TeamManagement extends Component
{
    // Team Member Form
    public $isAddingMember   = false;
    public $isEditingMember  = false;
    public $memberId;
    public $memberName;
    public $memberEmail;
    public $memberPassword;
    public $memberRole       = 'Team Member';
    public $memberIsActive   = true;

    // Block / Unblock Modal
    public bool    $showBlockModal     = false;
    public ?int    $blockUserId        = null;
    public string  $blockUserName      = '';
    public string  $blockUserEmail     = '';
    public bool    $blockUserIsBlocked = false;

    // Delete Modal
    public bool    $showDeleteModal = false;
    public ?int    $deleteUserId    = null;
    public string  $deleteUserName  = '';
    public string  $deleteUserEmail = '';

    // Active Sessions Modal
    public bool   $showSessionsModal   = false;
    public ?int   $sessionsUserId      = null;
    public string $sessionsUserName    = '';
    public string $sessionsUserEmail   = '';
    public string $sessionsUserRole    = '';
    public bool   $sessionsUserIsSelf  = false;
    public array  $activeSessionsList  = [];

    // --- Team Management ---

    public function showAddMemberForm()
    {
        $this->resetMemberForm();
        $this->isAddingMember = true;
    }

    public function editMember($id)
    {
        $this->resetMemberForm();
        $user = User::findOrFail($id);

        $this->memberId    = $user->id;
        $this->memberName  = $user->name;
        $this->memberEmail = $user->email;
        $this->memberRole  = $user->roles->first()->name ?? 'Team Member';

        // Pre-fill the current password by decrypting the stored copy.
        // If decryption fails (no encrypted copy exists yet, e.g. for
        // accounts created before this feature existed) leave it blank.
        $this->memberPassword = $this->decryptPasswordSafely($user->password_encrypted);

        $this->isEditingMember = true;
    }

    public function saveMember()
    {
        $this->validate([
            'memberName'  => 'required|string|max:255',
            'memberEmail' => 'required|email|max:255|unique:users,email,' . $this->memberId,
            'memberRole'  => 'required|in:Super Admin,Team Member',
        ]);

        if ($this->isAddingMember) {
            $this->validate([
                'memberPassword' => 'required|string|min:8',
            ]);

            $user = User::create([
                'name'              => $this->memberName,
                'email'             => $this->memberEmail,
                'password'          => Hash::make($this->memberPassword),
                'password_encrypted' => Crypt::encryptString($this->memberPassword),
            ]);

            $user->assignRole($this->memberRole);

            // Send email to the new team member
            try {
                \Illuminate\Support\Facades\Mail::to($user->email)->send(new \App\Mail\TeamMemberAdded($user, $this->memberPassword));
                $this->dispatch('toast', type: 'success', message: 'Team member added and email sent successfully!');
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Failed to send team member added email', ['error' => $e->getMessage()]);
                $this->dispatch('toast', type: 'error', message: 'Team member added, but email failed to send. Check SMTP settings.');
            }
        } elseif ($this->isEditingMember) {
            $user = User::findOrFail($this->memberId);

            $user->update([
                'name'  => $this->memberName,
                'email' => $this->memberEmail,
            ]);

            // Since the field is now pre-filled with the current password,
            // "changed" means it no longer matches what was loaded. Compare
            // against the decrypted original rather than requiring blank.
            $originalPassword = $this->decryptPasswordSafely($user->password_encrypted);
            $newPassword = (string) ($this->memberPassword ?? '');
            $passwordChanged = false;

            if ($newPassword !== '' && $newPassword !== $originalPassword) {
                $this->validate([
                    'memberPassword' => 'string|min:8',
                ]);

                $user->update([
                    'password'           => Hash::make($newPassword),
                    'password_encrypted' => Crypt::encryptString($newPassword),
                ]);
                $passwordChanged = true;

                // Force logout across every active device/browser/session,
                // keeping only the current admin's own session if editing self.
                $isSelf = $user->id === Auth::id();
                \App\Support\UserSessionManager::invalidateAllSessions(
                    $user,
                    exceptSessionId: $isSelf ? session()->getId() : null,
                    broadcast: !$isSelf
                );
                if ($isSelf) {
                    session()->put('auth_session_issued_at', microtime(true));
                    session()->put('auth_password_hash', (string) $user->fresh()->getAuthPassword());
                }
            }

            $user->syncRoles([$this->memberRole]);

            $this->dispatch(
                'toast',
                type: 'success',
                message: $passwordChanged
                    ? 'Password updated and team member logged out from all active sessions.'
                    : 'Team member updated successfully.'
            );
        }

        $this->resetMemberForm();
    }

    /**
     * Decrypt a stored password safely. Returns '' if null, missing,
     * or undecryptable (e.g. APP_KEY rotated, or legacy row with no
     * encrypted copy stored yet).
     */
    private function decryptPasswordSafely(?string $encrypted): string
    {
        if (empty($encrypted)) {
            return '';
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable $e) {
            return '';
        }
    }

    // ── Block / Unblock Modal ──────────────────────────────────────

    public function openBlockModal(int $id): void
    {
        $user = User::findOrFail($id);
        if ($user->id === Auth::id()) return;

        $this->blockUserId        = $id;
        $this->blockUserName      = $user->name;
        $this->blockUserEmail     = $user->email;
        $this->blockUserIsBlocked = (bool) $user->is_blocked;
        $this->showBlockModal     = true;
    }

    public function confirmBlock(): void
    {
        $user = User::findOrFail($this->blockUserId);
        if ($user->id === Auth::id()) return;

        $user->is_blocked = ! $user->is_blocked;
        $user->save();

        if ($user->is_blocked) {
            \App\Support\UserSessionManager::invalidateAllSessions(
                $user,
                reason: 'Your account has been blocked. Please contact your administrator.'
            );
        }

        $this->closeBlockModal();
    }

    public function closeBlockModal(): void
    {
        $this->showBlockModal     = false;
        $this->blockUserId        = null;
        $this->blockUserName      = '';
        $this->blockUserEmail     = '';
        $this->blockUserIsBlocked = false;
    }

    // ── Delete (kept for hard-delete if needed) ────────────────────

    public function openDeleteModal(int $id): void
    {
        $user = User::findOrFail($id);
        if ($user->id === Auth::id()) return;

        $this->deleteUserId    = $id;
        $this->deleteUserName  = $user->name;
        $this->deleteUserEmail = $user->email;
        $this->showDeleteModal = true;
    }

    public function confirmDelete(): void
    {
        $user = User::findOrFail($this->deleteUserId);
        if ($user->id === Auth::id()) return;

        // Soft delete: preserves the row so historical messages can still
        // resolve their sender (via Message::sender()->withTrashed()).
        // Also invalidate all active sessions so a deleted user is immediately
        // logged out everywhere and can no longer authenticate.
        \App\Support\UserSessionManager::invalidateAllSessions(
            $user,
            reason: 'Your account has been removed.'
        );
        $user->delete();

        $this->closeDeleteModal();
    }

    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deleteUserId    = null;
        $this->deleteUserName  = '';
        $this->deleteUserEmail = '';
    }

    public function cancelMemberForm()
    {
        $this->resetMemberForm();
    }

    private function resetMemberForm()
    {
        $this->isAddingMember  = false;
        $this->isEditingMember = false;
        $this->memberId        = null;
        $this->memberName      = '';
        $this->memberEmail     = '';
        $this->memberPassword  = '';
        $this->memberRole      = 'Team Member';
        $this->memberIsActive  = true;
    }

    // ── Active Sessions Modal ──────────────────────────────────────

    public function openSessionsModal(int $id): void
    {
        abort_unless(Auth::user()?->hasRole('Super Admin'), 403);
        $user = User::with('roles')->findOrFail($id);

        $this->sessionsUserId     = $user->id;
        $this->sessionsUserName   = $user->name;
        $this->sessionsUserEmail  = $user->email;
        $this->sessionsUserRole   = $user->roles->first()?->name ?? 'Team Member';
        $this->sessionsUserIsSelf = $user->id === Auth::id();
        $this->showSessionsModal  = true;

        $this->refreshSessionsList();
    }

    public function refreshSessionsList(): void
    {
        if (!$this->sessionsUserId) {
            $this->activeSessionsList = [];
            return;
        }

        $this->activeSessionsList = \App\Support\UserSessionManager::getActiveSessionsForUser(
            $this->sessionsUserId,
            session()->getId()
        );
    }

    public function logoutSession(string $sessionId): void
    {
        abort_unless(Auth::user()?->hasRole('Super Admin'), 403);
        if (!$this->sessionsUserId) {
            return;
        }
        if ($this->sessionsUserIsSelf && $sessionId === session()->getId()) {
            $this->dispatch('toast', type: 'error', message: 'Cannot log out your current active admin session from here.');
            return;
        }

        $user = User::findOrFail($this->sessionsUserId);
        $removed = \App\Support\UserSessionManager::invalidateSingleSession($user, $sessionId);
        $this->refreshSessionsList();

        $this->dispatch(
            'toast',
            type: $removed ? 'success' : 'info',
            message: $removed
                ? "{$user->name} has been logged out from that device."
                : 'Session was already expired or removed.'
        );
    }

    public function logoutAllSessions(): void
    {
        abort_unless(Auth::user()?->hasRole('Super Admin'), 403);
        if (!$this->sessionsUserId) {
            return;
        }

        $user = User::findOrFail($this->sessionsUserId);
        $isSelf = $user->id === Auth::id();
        \App\Support\UserSessionManager::invalidateAllSessions(
            $user,
            exceptSessionId: $isSelf ? session()->getId() : null,
            broadcast: !$isSelf,
            reason: 'Signed out from all devices by administrator.'
        );
        $this->refreshSessionsList();

        $this->dispatch(
            'toast',
            type: 'success',
            message: $isSelf
                ? 'Signed out from all other devices.'
                : "{$user->name} has been logged out from all active devices."
        );
    }

    public function closeSessionsModal(): void
    {
        $this->showSessionsModal  = false;
        $this->sessionsUserId     = null;
        $this->sessionsUserName   = '';
        $this->sessionsUserEmail  = '';
        $this->sessionsUserRole   = '';
        $this->sessionsUserIsSelf = false;
        $this->activeSessionsList = [];
    }

    public function render()
    {
        $users = User::with('roles')->get();
        $sessionsByUser = \App\Support\UserSessionManager::getActiveSessionsByUser(
            $users->pluck('id')->all(),
            session()->getId()
        );

        if ($this->showSessionsModal && $this->sessionsUserId) {
            $this->activeSessionsList = $sessionsByUser[$this->sessionsUserId] ?? [];
        }

        return view('livewire.team-management', [
            'users'          => $users,
            'sessionsByUser' => $sessionsByUser,
        ])->layout('layouts.whatsapp');
    }
}
