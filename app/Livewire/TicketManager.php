<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Ticket;
use App\Models\Task;
use App\Models\User;
use App\Models\Contact;
use App\Models\Conversation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class TicketManager extends Component
{
    use WithPagination;

    // Filters
    public string $search         = '';
    public string $priorityFilter = 'all';  // 'all', 'high', 'medium', 'low'
    public string $statusFilter   = 'all';  // 'all', 'open', 'in_progress', 'resolved', 'closed'
    public string $assignedFilter = 'all';
    public string $categoryFilter = 'all';

    // View Mode & Tasks Panel
    public string  $viewMode          = 'split'; // 'split', 'tickets', 'tasks'
    public string  $taskFilter        = 'all';   // 'all', 'today', 'overdue', 'me', 'completed'
    public bool    $showTaskModal     = false;
    public string  $taskTitle         = '';
    public string  $taskDescription   = '';
    public string  $taskPriority      = 'medium'; // 'urgent', 'high', 'medium', 'low'
    public string  $taskType          = 'follow_up'; // 'follow_up', 'call', 'reminder', 'to_do', 'payment'
    public ?string $taskDueDate       = null;
    public ?string $taskDueTime       = '10:00';
    public ?int    $taskAssignedTo    = null;
    public ?int    $taskContactId     = null;
    public string  $taskContactSearch = '';

    // Detail slide-over / modal
    public bool   $showDetailModal    = false;
    public ?int   $selectedTicketId   = null;
    public string $detailStatus       = 'open';
    public string $detailPriority     = 'medium';
    public ?int   $detailAssignedTo   = null;
    public string $detailNotes        = '';
    public string $detailResolution   = '';

    protected $queryString = [
        'search'         => ['except' => ''],
        'priorityFilter' => ['except' => 'all'],
        'statusFilter'   => ['except' => 'all'],
        'viewMode'       => ['except' => 'split'],
    ];

    public function mount(): void
    {
        $this->taskDueDate = Carbon::tomorrow()->format('Y-m-d');
        $this->taskDueTime = '10:00';
        $this->taskAssignedTo = auth()->id();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingPriorityFilter(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function setPriorityFilter(string $priority): void
    {
        $this->priorityFilter = $priority;
        $this->resetPage();
    }

    public function setStatusFilter(string $status): void
    {
        $this->statusFilter = $status;
        $this->resetPage();
    }

    public function setAssignedFilter(string $assigned): void
    {
        $this->assignedFilter = $assigned;
        $this->resetPage();
    }

    public function setViewMode(string $mode): void
    {
        $this->viewMode = $mode;
    }

    public function setTaskFilter(string $filter): void
    {
        $this->taskFilter = $filter;
    }

    public function toggleTaskComplete(int $taskId): void
    {
        $task = Task::find($taskId);
        if (!$task) return;

        if ($task->status === 'completed') {
            $task->update([
                'status'       => 'pending',
                'completed_at' => null,
                'completed_by' => null,
            ]);
            $this->dispatch('toast', type: 'info', message: "Task marked as to-do.");
        } else {
            $task->update([
                'status'       => 'completed',
                'completed_at' => now(),
                'completed_by' => auth()->id(),
            ]);
            $this->dispatch('toast', type: 'success', message: "✓ Task '{$task->title}' marked as completed!");
        }

        Cache::forget('my_tasks_count_' . auth()->id());
        Cache::forget('overdue_tasks_count');
    }

    public function openCreateTaskModal(?int $contactId = null): void
    {
        $this->taskTitle         = '';
        $this->taskDescription   = '';
        $this->taskPriority      = 'medium';
        $this->taskType          = 'follow_up';
        $this->taskDueDate       = Carbon::tomorrow()->format('Y-m-d');
        $this->taskDueTime       = '10:00';
        $this->taskAssignedTo    = auth()->id();
        $this->taskContactId     = $contactId;
        $this->taskContactSearch = '';
        if ($contactId) {
            $c = Contact::find($contactId);
            if ($c) {
                $this->taskContactSearch = $c->name ?: $c->phone;
            }
        }
        $this->resetErrorBag();
        $this->showTaskModal = true;
    }

    public function openCreateTaskForTicket(int $ticketId): void
    {
        $ticket = Ticket::with('contact')->find($ticketId);
        if (!$ticket) return;

        $this->openCreateTaskModal($ticket->contact_id);
        $this->taskTitle      = 'Follow-up on Ticket #' . ($ticket->ticket_number ?: $ticket->id) . ': ' . $ticket->subject;
        $this->taskAssignedTo = $ticket->assigned_to ?: auth()->id();
        $this->taskPriority   = in_array($ticket->priority, ['urgent', 'high', 'medium', 'low'], true) ? $ticket->priority : 'medium';
        if ($ticket->description) {
            $this->taskDescription = "Ticket context:\n" . $ticket->description;
        }
    }

    public function closeCreateTaskModal(): void
    {
        $this->showTaskModal = false;
        $this->resetErrorBag();
    }

    public function setTaskDueDatePreset(string $preset): void
    {
        $this->taskDueDate = match ($preset) {
            'today'       => Carbon::today()->format('Y-m-d'),
            'tomorrow'    => Carbon::tomorrow()->format('Y-m-d'),
            'in_2_days'   => Carbon::today()->addDays(2)->format('Y-m-d'),
            'next_monday' => Carbon::today()->next(Carbon::MONDAY)->format('Y-m-d'),
            default       => Carbon::today()->format('Y-m-d'),
        };
    }

    public function selectTaskContact(?int $contactId): void
    {
        $this->taskContactId = $contactId;
        if ($contactId) {
            $c = Contact::find($contactId);
            $this->taskContactSearch = $c ? ($c->name ?: $c->phone) : '';
        } else {
            $this->taskContactSearch = '';
        }
    }

    public function createTask(): void
    {
        $this->validate([
            'taskTitle'       => 'required|string|min:2|max:255',
            'taskPriority'    => 'required|in:urgent,high,medium,low',
            'taskType'        => 'required|string|max:50',
            'taskDueDate'     => 'nullable|date',
            'taskDueTime'     => 'nullable|string',
            'taskAssignedTo'  => 'nullable|exists:users,id',
            'taskContactId'   => 'nullable|exists:contacts,id',
            'taskDescription' => 'nullable|string|max:2000',
        ], [
            'taskTitle.required' => 'Please provide a task title or action item.',
            'taskTitle.min'      => 'Title must be at least 2 characters.',
        ]);

        $dueAt = null;
        if ($this->taskDueDate) {
            $timeStr = $this->taskDueTime ?: '10:00';
            try {
                $dueAt = Carbon::parse("{$this->taskDueDate} {$timeStr}");
            } catch (\Throwable $e) {
                $dueAt = Carbon::parse($this->taskDueDate);
            }
        }

        $convId = null;
        if ($this->taskContactId) {
            $conv = Conversation::where('contact_id', $this->taskContactId)->latest('id')->first();
            if ($conv) {
                $convId = $conv->id;
            }
        }

        $task = Task::create([
            'title'           => trim($this->taskTitle),
            'description'     => trim($this->taskDescription) ?: null,
            'priority'        => $this->taskPriority,
            'type'            => $this->taskType,
            'status'          => 'pending',
            'created_by'      => auth()->id(),
            'assigned_to'     => $this->taskAssignedTo ?: auth()->id(),
            'contact_id'      => $this->taskContactId,
            'conversation_id' => $convId,
            'due_at'          => $dueAt,
        ]);

        Cache::forget('my_tasks_count_' . auth()->id());
        Cache::forget('overdue_tasks_count');

        $this->closeCreateTaskModal();
        $this->dispatch('toast', type: 'success', message: "Task '{$task->title}' scheduled!");
        $this->dispatch('task-created');
    }

    public function getSuggestedContactsProperty()
    {
        $q = trim($this->taskContactSearch);
        if ($q === '') {
            return Contact::orderByDesc('updated_at')->limit(8)->get();
        }

        return Contact::where(function ($query) use ($q) {
            $query->where('name', 'like', "%{$q}%")
                  ->orWhere('phone', 'like', "%{$q}%");
        })->limit(10)->get();
    }

    public function deleteTask(int $taskId): void
    {
        $task = Task::find($taskId);
        if ($task) {
            $task->delete();
            Cache::forget('my_tasks_count_' . auth()->id());
            Cache::forget('overdue_tasks_count');
            $this->dispatch('toast', type: 'info', message: "Task removed.");
        }
    }

    public function openTicketDetail(int $ticketId): void
    {
        $ticket = Ticket::with(['conversation.contact', 'message', 'creator', 'assignedUser'])->find($ticketId);
        if (!$ticket) {
            $this->dispatch('toast', type: 'error', message: 'Ticket not found.');
            return;
        }

        $user = auth()->user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));

        // Authorization check: Team members can ONLY view tickets assigned to them
        if (!$isSuperAdmin && (int)$ticket->assigned_to !== (int)$user->id) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized: You can only view tickets assigned to you.');
            return;
        }

        $this->selectedTicketId = $ticketId;
        $this->detailStatus     = $ticket->status;
        $this->detailPriority   = $ticket->priority;
        $this->detailAssignedTo = $ticket->assigned_to;
        $this->detailNotes      = (string)($ticket->internal_notes ?? '');
        $this->detailResolution = (string)($ticket->resolution_notes ?? '');
        $this->showDetailModal  = true;
    }

    public function closeTicketDetail(): void
    {
        $this->showDetailModal    = false;
        $this->selectedTicketId   = null;
        $this->detailNotes        = '';
        $this->detailResolution   = '';
    }

    public function updateTicketStatus(int $ticketId, string $status): void
    {
        $ticket = Ticket::find($ticketId);
        if (!$ticket) return;

        $user = auth()->user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));

        if (!$isSuperAdmin && (int)$ticket->assigned_to !== (int)$user->id) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized: You can only update tickets assigned to you.');
            return;
        }

        $ticket->status = $status;
        if ($status === 'resolved') {
            $ticket->resolved_at = now();
        } elseif ($status === 'closed') {
            $ticket->closed_at = now();
        } else {
            $ticket->resolved_at = null;
            $ticket->closed_at   = null;
        }
        $ticket->save();
        $this->bustTicketCaches($ticket);

        if ($this->selectedTicketId === $ticketId) {
            $this->detailStatus = $status;
        }

        $statusLabel = match($status) {
            'resolved'    => 'Resolved',
            'in_progress' => 'In Progress',
            'closed'      => 'Closed',
            default       => 'Open',
        };

        $msg = "Ticket #{$ticket->ticket_number} status changed to {$statusLabel}";

        $this->dispatch('toast', type: 'success', message: $msg, title: 'Status Updated');
        $this->dispatch('ticket-status-updated', [
            'ticket_id'     => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'status'        => $status,
            'status_label'  => $statusLabel,
            'message'       => $msg,
        ]);
        $this->js("window.Toast?.success ? window.Toast.success(" . json_encode($msg) . ", { title: 'Status Updated' }) : null");
    }

    public function updateTicketPriority(int $ticketId, string $priority): void
    {
        $ticket = Ticket::find($ticketId);
        if (!$ticket) return;

        $user = auth()->user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));

        if (!$isSuperAdmin && (int)$ticket->assigned_to !== (int)$user->id) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized: You can only update tickets assigned to you.');
            return;
        }

        if (in_array($priority, ['high', 'medium', 'low'], true)) {
            $ticket->priority = $priority;
            $ticket->save();
            $this->bustTicketCaches($ticket);

            if ($this->selectedTicketId === $ticketId) {
                $this->detailPriority = $priority;
            }

            $priorityLabel = ucfirst($priority);
            $msg = "Ticket #{$ticket->ticket_number} priority changed to {$priorityLabel}";

            $this->dispatch('toast', type: 'success', message: $msg, title: 'Priority Updated');
            $this->dispatch('ticket-priority-updated', [
                'ticket_id'      => $ticket->id,
                'ticket_number'  => $ticket->ticket_number,
                'priority'       => $priority,
                'priority_label' => $priorityLabel,
                'message'        => $msg,
            ]);
            $this->js("window.Toast?.success ? window.Toast.success(" . json_encode($msg) . ", { title: 'Priority Updated' }) : null");
        }
    }

    public function updateTicketAssignee(int $ticketId, $userId): void
    {
        $user = auth()->user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));

        // Strict authorization: Team members cannot reassign tickets to other team members or superadmin
        if (!$isSuperAdmin) {
            $this->dispatch('toast', type: 'error', message: 'Permission Denied: Team members cannot assign or reassign tickets to other members or administrators.');
            return;
        }

        $ticket = Ticket::find($ticketId);
        if (!$ticket) return;

        $targetUserId = (!empty($userId) && is_numeric($userId)) ? (int)$userId : null;
        $ticket->assigned_to = $targetUserId;
        $ticket->save();
        $this->bustTicketCaches($ticket);

        if ($targetUserId && $ticket->conversation_id) {
            $conv = Conversation::find($ticket->conversation_id);
            if ($conv) {
                $conv->assignedUsers()->sync([$targetUserId]);
                $updates = [
                    'visibility_mode' => Conversation::VISIBILITY_PRIVATE,
                    'claimed_by'      => $targetUserId,
                ];
                $conv->update($updates);
                $conv->messages()->where('is_approved_for_team', false)->update(['is_approved_for_team' => true]);

                foreach (User::all() as $u) {
                    \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $u->id);
                    \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $u->id);
                }
                \Illuminate\Support\Facades\Cache::forget('active_conv_' . $conv->id . '_' . $targetUserId);
                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $conv->id);
            }
        }

        if ($this->selectedTicketId === $ticketId) {
            $this->detailAssignedTo = $targetUserId;
        }

        $assignedUser = $targetUserId ? User::find($targetUserId) : null;
        $assigneeName = $assignedUser ? ($assignedUser->id === auth()->id() ? 'You' : $assignedUser->name) : 'Unassigned';

        $msg = "Ticket #{$ticket->ticket_number} assigned to {$assigneeName}";
        $this->dispatch('toast', type: 'success', message: $msg, title: 'Assignee Updated');
        $this->dispatch('ticket-status-updated', [
            'ticket_id'     => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'status'        => $ticket->status,
            'status_label'  => 'Assigned to ' . $assigneeName,
            'message'       => $msg,
        ]);
        $this->js("window.Toast?.success ? window.Toast.success(" . json_encode($msg) . ", { title: 'Assignee Updated' }) : null");
    }

    public function saveTicketDetail(): void
    {
        if (!$this->selectedTicketId) return;

        $ticket = Ticket::find($this->selectedTicketId);
        if (!$ticket) return;

        $user = auth()->user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));

        if (!$isSuperAdmin && (int)$ticket->assigned_to !== (int)$user->id) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized: You can only edit tickets assigned to you.');
            return;
        }

        $ticket->status   = $this->detailStatus;
        $ticket->priority = $this->detailPriority;

        // Security check: Only Super Admin can change the assignee!
        if ($isSuperAdmin) {
            $ticket->assigned_to = $this->detailAssignedTo ?: null;
        }

        $ticket->internal_notes   = $this->detailNotes ?: null;
        $ticket->resolution_notes = $this->detailResolution ?: null;

        if ($this->detailStatus === 'resolved' && !$ticket->resolved_at) {
            $ticket->resolved_at = now();
        } elseif ($this->detailStatus === 'closed' && !$ticket->closed_at) {
            $ticket->closed_at = now();
        }

        $ticket->save();
        $this->bustTicketCaches($ticket);

        if ($isSuperAdmin && $ticket->assigned_to && $ticket->conversation_id) {
            $conv = Conversation::find($ticket->conversation_id);
            if ($conv) {
                $conv->assignedUsers()->sync([$ticket->assigned_to]);
                $updates = [
                    'visibility_mode' => Conversation::VISIBILITY_PRIVATE,
                    'claimed_by'      => $ticket->assigned_to,
                ];
                $conv->update($updates);
                $conv->messages()->where('is_approved_for_team', false)->update(['is_approved_for_team' => true]);

                foreach (User::all() as $u) {
                    \Illuminate\Support\Facades\Cache::increment('contacts_sync_version_' . $u->id);
                    \Illuminate\Support\Facades\Cache::forget('inbox_stats_' . $u->id);
                }
                \Illuminate\Support\Facades\Cache::forget('active_conv_' . $conv->id . '_' . $ticket->assigned_to);
                \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $conv->id);
            }
        }

        $msg = "Ticket #{$ticket->ticket_number} updated successfully.";
        $this->dispatch('toast', type: 'success', message: $msg, title: 'Ticket Saved');
        $this->js("window.Toast?.success ? window.Toast.success(" . json_encode($msg) . ", { title: 'Ticket Saved' }) : null");
        $this->closeTicketDetail();
    }

    public function deleteTicket(int $ticketId): void
    {
        $user = auth()->user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));

        if (!$isSuperAdmin) {
            $this->dispatch('toast', type: 'error', message: 'Unauthorized: Only Super Administrators can delete tickets.');
            return;
        }

        $ticket = Ticket::find($ticketId);
        if ($ticket) {
            $num = $ticket->ticket_number;
            $ticket->delete();
            $this->bustTicketCaches($ticket);

            $msg = "Ticket #{$num} removed.";
            $this->dispatch('toast', type: 'success', message: $msg, title: 'Ticket Deleted');
            $this->js("window.Toast?.success ? window.Toast.success(" . json_encode($msg) . ", { title: 'Ticket Deleted' }) : null");
        }

        if ($this->selectedTicketId === $ticketId) {
            $this->closeTicketDetail();
        }
    }

    private function bustTicketCaches(Ticket $ticket): void
    {
        \Illuminate\Support\Facades\Cache::forget('open_tickets_count');
        if ($ticket->conversation_id) {
            \Illuminate\Support\Facades\Cache::forget('messages_conv_' . $ticket->conversation_id);
            try {
                $userIds = \App\Models\User::pluck('id');
                foreach ($userIds as $uid) {
                    \Illuminate\Support\Facades\Cache::forget('active_conv_' . $ticket->conversation_id . '_' . $uid);
                    \Illuminate\Support\Facades\Cache::forget('msgs_' . $uid . '_conv_' . $ticket->conversation_id . '_count_50');
                }
            } catch (\Throwable $e) {}
        }
    }

    public function render()
    {
        $user = auth()->user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || $user->hasRole('Admin'));

        $query = Ticket::query()->with([
            'conversation.contact',
            'message',
            'creator',
            'assignedUser',
        ]);

        // CRITICAL REQUIREMENT: If team member, they can NEVER see tickets assigned to others
        if (!$isSuperAdmin) {
            $query->where('assigned_to', $user->id);
        }

        // Search Filter
        if (!empty($this->search)) {
            $s = trim($this->search);
            $query->where(function ($q) use ($s) {
                $q->where('ticket_number', 'like', "%{$s}%")
                  ->orWhere('subject', 'like', "%{$s}%")
                  ->orWhere('description', 'like', "%{$s}%")
                  ->orWhereHas('contact', function ($cq) use ($s) {
                      $cq->where('name', 'like', "%{$s}%")
                         ->orWhere('phone', 'like', "%{$s}%");
                  });
            });
        }

        // Priority Filter (High, Medium, Low)
        if ($this->priorityFilter !== 'all') {
            $query->where('priority', $this->priorityFilter);
        }

        // Status Filter
        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        // Agent Filter (Super Admin only - Team members only ever see their own)
        if ($isSuperAdmin && $this->assignedFilter !== 'all') {
            if ($this->assignedFilter === 'me') {
                $query->where('assigned_to', auth()->id());
            } elseif ($this->assignedFilter === 'unassigned') {
                $query->whereNull('assigned_to');
            } else {
                $query->where('assigned_to', (int)$this->assignedFilter);
            }
        }

        // Category Filter
        if ($this->categoryFilter !== 'all') {
            $query->where('category', $this->categoryFilter);
        }

        // Total Counts & Statistics (scoped to assigned tickets for team members)
        if (!$isSuperAdmin) {
            $baseTkt = Ticket::where('assigned_to', $user->id);
            $stats = [
                'total'       => (clone $baseTkt)->count(),
                'my_tickets'  => (clone $baseTkt)->whereNotIn('status', ['resolved', 'closed'])->count(),
                'my_total'    => (clone $baseTkt)->count(),
                'high'        => (clone $baseTkt)->where('priority', 'high')->count(),
                'medium'      => (clone $baseTkt)->where('priority', 'medium')->count(),
                'low'         => (clone $baseTkt)->where('priority', 'low')->count(),
                'open'        => (clone $baseTkt)->where('status', 'open')->count(),
                'in_progress' => (clone $baseTkt)->where('status', 'in_progress')->count(),
                'resolved'    => (clone $baseTkt)->where('status', 'resolved')->count(),
            ];
        } else {
            $stats = [
                'total'       => Ticket::count(),
                'my_tickets'  => Ticket::where('assigned_to', auth()->id())->whereNotIn('status', ['resolved', 'closed'])->count(),
                'my_total'    => Ticket::where('assigned_to', auth()->id())->count(),
                'high'        => Ticket::where('priority', 'high')->count(),
                'medium'      => Ticket::where('priority', 'medium')->count(),
                'low'         => Ticket::where('priority', 'low')->count(),
                'open'        => Ticket::where('status', 'open')->count(),
                'in_progress' => Ticket::where('status', 'in_progress')->count(),
                'resolved'    => Ticket::where('status', 'resolved')->count(),
            ];
        }

        $tickets = $query->latest()->paginate(12);
        $agents  = $isSuperAdmin ? User::orderBy('name')->get() : collect([$user]);

        $selectedTicket = null;
        if ($this->selectedTicketId) {
            $selQuery = Ticket::with(['conversation.contact', 'message', 'creator', 'assignedUser']);
            if (!$isSuperAdmin) {
                $selQuery->where('assigned_to', $user->id);
            }
            $selectedTicket = $selQuery->find($this->selectedTicketId);
        }

        // Query tasks for the right column (scoped to assigned user for team members)
        $tasksQuery = Task::query()->with(['contact', 'assignedUser', 'conversation']);
        if (!$isSuperAdmin) {
            $tasksQuery->where('assigned_to', $user->id);
        }

        if ($this->taskFilter === 'today') {
            $tasksQuery->whereDate('due_at', Carbon::today())->whereNotIn('status', ['completed', 'cancelled']);
        } elseif ($this->taskFilter === 'overdue') {
            $tasksQuery->where('due_at', '<', Carbon::now())->whereNotIn('status', ['completed', 'cancelled']);
        } elseif ($this->taskFilter === 'me') {
            $tasksQuery->where('assigned_to', auth()->id())->whereNotIn('status', ['completed', 'cancelled']);
        } elseif ($this->taskFilter === 'pending') {
            $tasksQuery->whereNotIn('status', ['completed', 'cancelled']);
        } elseif ($this->taskFilter === 'completed') {
            $tasksQuery->where('status', 'completed');
        }
        $tasks = $tasksQuery->orderByRaw("CASE WHEN status = 'completed' THEN 2 ELSE 1 END")
            ->orderBy('due_at')
            ->orderByDesc('created_at')
            ->limit(40)
            ->get();

        if (!$isSuperAdmin) {
            $baseTask = Task::where('assigned_to', $user->id);
            $taskStats = [
                'total'     => (clone $baseTask)->count(),
                'pending'   => (clone $baseTask)->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'due_today' => (clone $baseTask)->whereDate('due_at', Carbon::today())->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'overdue'   => (clone $baseTask)->where('due_at', '<', Carbon::now())->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'my_tasks'  => (clone $baseTask)->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'completed' => (clone $baseTask)->where('status', 'completed')->count(),
            ];
        } else {
            $taskStats = [
                'total'     => Task::count(),
                'pending'   => Task::whereNotIn('status', ['completed', 'cancelled'])->count(),
                'due_today' => Task::whereDate('due_at', Carbon::today())->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'overdue'   => Task::where('due_at', '<', Carbon::now())->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'my_tasks'  => Task::where('assigned_to', auth()->id())->whereNotIn('status', ['completed', 'cancelled'])->count(),
                'completed' => Task::where('status', 'completed')->count(),
            ];
        }

        return view('livewire.ticket-manager', [
            'tickets'         => $tickets,
            'stats'           => $stats,
            'agents'          => $agents,
            'selectedTicket'  => $selectedTicket,
            'tasks'           => $tasks,
            'taskStats'       => $taskStats,
            'isSuperAdmin'   => $isSuperAdmin,
            'viewMode'        => $this->viewMode,
            'taskFilter'      => $this->taskFilter,
            'search'          => $this->search,
            'priorityFilter'  => $this->priorityFilter,
            'statusFilter'    => $this->statusFilter,
            'assignedFilter'  => $this->assignedFilter,
            'categoryFilter'  => $this->categoryFilter,
            'showTaskModal'   => $this->showTaskModal,
            'showDetailModal' => $this->showDetailModal,
        ])->layout('layouts.whatsapp');
    }
}
