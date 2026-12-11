<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Task;
use App\Models\User;
use App\Models\Conversation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class TaskManager extends Component
{
    use WithPagination;

    // Filters & View Modes
    public string $search         = '';
    public string $statusFilter   = 'all';     // 'all', 'todo', 'in_progress', 'completed'
    public string $priorityFilter = 'all';     // 'all', 'urgent', 'high', 'normal', 'low'
    public string $dueFilter      = 'all';     // 'all', 'today', 'upcoming', 'overdue'
    public string $assigneeFilter = 'me';      // default to 'me' so agents see their action items, or 'all'
    public string $viewMode       = 'list';    // 'list' or 'kanban'

    // Create / Edit Modal State
    public bool   $showModal          = false;
    public ?int   $editingTaskId      = null;
    public string $formTitle          = '';
    public string $formDescription    = '';
    public string $formPriority       = 'normal';
    public string $formStatus         = 'todo';
    public string $formType           = 'Follow-up';
    public ?string $formDueDate       = '';
    public ?string $formDueTime       = '17:00';
    public ?int   $formAssignedTo     = null;
    public ?int   $formConversationId = null;
    public array  $formSubtasks       = [];
    public string $newSubtaskInput    = '';

    protected $queryString = [
        'search'         => ['except' => ''],
        'statusFilter'   => ['except' => 'all'],
        'priorityFilter' => ['except' => 'all'],
        'dueFilter'      => ['except' => 'all'],
        'assigneeFilter' => ['except' => 'all'],
        'viewMode'       => ['except' => 'list'],
    ];

    public function mount(): void
    {
        // If query parameters set conversation_id from chat link:
        if (request()->has('new_for_conv')) {
            $convId = (int)request()->get('new_for_conv');
            $this->openCreateModal($convId);
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function setStatusFilter(string $status): void
    {
        $this->statusFilter = $status;
        $this->resetPage();
    }

    public function setPriorityFilter(string $priority): void
    {
        $this->priorityFilter = $priority;
        $this->resetPage();
    }

    public function setDueFilter(string $due): void
    {
        $this->dueFilter = $due;
        $this->resetPage();
    }

    public function setAssigneeFilter(string $assignee): void
    {
        $this->assigneeFilter = $assignee;
        $this->resetPage();
    }

    public function setViewMode(string $mode): void
    {
        $this->viewMode = in_array($mode, ['list', 'kanban']) ? $mode : 'list';
    }

    /* ─────────────────────────────────────────────────────────────
     |  Task Actions
     |──────────────────────────────────────────────────────────── */

    public function toggleTaskComplete(int $taskId): void
    {
        $task = Task::find($taskId);
        if (!$task) return;

        if ($task->status === 'completed') {
            $task->status = 'todo';
            $task->completed_at = null;
            $task->completed_by = null;
            $msg = "Task \"{$task->title}\" marked as To Do";
        } else {
            $task->status = 'completed';
            $task->completed_at = now();
            $task->completed_by = Auth::id();
            $msg = "Task \"{$task->title}\" marked as Completed! ✓";
        }

        $task->save();
        $this->bustTaskCaches($task);

        $this->dispatch('toast', type: 'success', message: $msg, title: 'Task Updated');
        $this->dispatch('task-status-updated', [
            'task_id' => $task->id,
            'status'  => $task->status,
            'message' => $msg,
        ]);
        $this->js("window.Toast?.success ? window.Toast.success(" . json_encode($msg) . ", { title: 'Task Updated' }) : null");
    }

    public function updateTaskStatus(int $taskId, string $status): void
    {
        $task = Task::find($taskId);
        if (!$task) return;

        if (!in_array($status, ['todo', 'in_progress', 'completed', 'cancelled'])) return;

        $task->status = $status;
        if ($status === 'completed') {
            $task->completed_at = now();
            $task->completed_by = Auth::id();
        } else {
            $task->completed_at = null;
            $task->completed_by = null;
        }

        $task->save();
        $this->bustTaskCaches($task);

        $statusLabel = $task->status_label;
        $msg = "Task \"{$task->title}\" moved to {$statusLabel}";

        $this->dispatch('toast', type: 'success', message: $msg, title: 'Task Moved');
        $this->dispatch('task-status-updated', [
            'task_id' => $task->id,
            'status'  => $task->status,
            'message' => $msg,
        ]);
        $this->js("window.Toast?.success ? window.Toast.success(" . json_encode($msg) . ", { title: 'Task Moved' }) : null");
    }

    public function updateTaskAssignee(int $taskId, $userId): void
    {
        $task = Task::find($taskId);
        if (!$task) return;

        $targetUserId = (!empty($userId) && is_numeric($userId)) ? (int)$userId : null;
        $task->assigned_to = $targetUserId;
        $task->save();
        $this->bustTaskCaches($task);

        $user = $targetUserId ? User::find($targetUserId) : null;
        $assigneeName = $user ? ($user->id === Auth::id() ? 'You' : $user->name) : 'Unassigned';
        $msg = "Task \"{$task->title}\" assigned to {$assigneeName}";

        $this->dispatch('toast', type: 'success', message: $msg, title: 'Assignee Updated');
        $this->js("window.Toast?.success ? window.Toast.success(" . json_encode($msg) . ", { title: 'Assignee Updated' }) : null");
    }

    public function toggleSubtask(int $taskId, int $index): void
    {
        $task = Task::find($taskId);
        if (!$task || empty($task->subtasks) || !isset($task->subtasks[$index])) return;

        $subtasks = $task->subtasks;
        $subtasks[$index]['done'] = !($subtasks[$index]['done'] ?? false);
        $task->subtasks = $subtasks;
        $task->save();
        $this->bustTaskCaches($task);
    }

    public function deleteTask(int $taskId): void
    {
        $task = Task::find($taskId);
        if ($task) {
            $title = $task->title;
            $task->delete();
            $this->bustTaskCaches($task);

            $msg = "Task \"{$title}\" deleted.";
            $this->dispatch('toast', type: 'success', message: $msg, title: 'Task Deleted');
            $this->js("window.Toast?.success ? window.Toast.success(" . json_encode($msg) . ", { title: 'Task Deleted' }) : null");
        }

        if ($this->editingTaskId === $taskId) {
            $this->closeModal();
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Modal Management
     |──────────────────────────────────────────────────────────── */

    public function openCreateModal(?int $conversationId = null): void
    {
        $this->editingTaskId      = null;
        $this->formTitle          = '';
        $this->formDescription    = '';
        $this->formPriority       = 'normal';
        $this->formStatus         = 'todo';
        $this->formType           = 'Follow-up';
        $this->formDueDate        = Carbon::today()->format('Y-m-d');
        $this->formDueTime        = '17:00';
        $this->formAssignedTo     = Auth::id();
        $this->formConversationId = $conversationId;
        $this->formSubtasks       = [];
        $this->newSubtaskInput    = '';
        $this->showModal          = true;
    }

    public function openEditModal(int $taskId): void
    {
        $task = Task::find($taskId);
        if (!$task) return;

        $this->editingTaskId      = $task->id;
        $this->formTitle          = $task->title;
        $this->formDescription    = (string)($task->description ?? '');
        $this->formPriority       = $task->priority;
        $this->formStatus         = $task->status;
        $this->formType           = $task->type;
        $this->formDueDate        = $task->due_at ? $task->due_at->format('Y-m-d') : '';
        $this->formDueTime        = $task->due_at ? $task->due_at->format('H:i') : '17:00';
        $this->formAssignedTo     = $task->assigned_to;
        $this->formConversationId = $task->conversation_id;
        $this->formSubtasks       = is_array($task->subtasks) ? $task->subtasks : [];
        $this->newSubtaskInput    = '';
        $this->showModal          = true;
    }

    public function closeModal(): void
    {
        $this->showModal     = false;
        $this->editingTaskId = null;
    }

    public function setDueDatePreset(string $preset): void
    {
        $now = Carbon::now();
        switch ($preset) {
            case 'today':
                $this->formDueDate = $now->format('Y-m-d');
                $this->formDueTime = '18:00';
                break;
            case 'tomorrow':
                $this->formDueDate = $now->addDay()->format('Y-m-d');
                $this->formDueTime = '10:00';
                break;
            case 'this_friday':
                $this->formDueDate = $now->next(Carbon::FRIDAY)->format('Y-m-d');
                $this->formDueTime = '17:00';
                break;
            case 'next_monday':
                $this->formDueDate = $now->next(Carbon::MONDAY)->format('Y-m-d');
                $this->formDueTime = '10:00';
                break;
        }
    }

    public function addSubtask(): void
    {
        $text = trim($this->newSubtaskInput);
        if ($text !== '') {
            $this->formSubtasks[] = [
                'title' => $text,
                'done'  => false,
            ];
            $this->newSubtaskInput = '';
        }
    }

    public function removeSubtask(int $index): void
    {
        if (isset($this->formSubtasks[$index])) {
            array_splice($this->formSubtasks, $index, 1);
        }
    }

    public function saveTask(): void
    {
        $this->validate([
            'formTitle'    => 'required|string|max:255',
            'formPriority' => 'required|in:urgent,high,normal,low',
            'formStatus'   => 'required|in:todo,in_progress,completed,cancelled',
            'formType'     => 'required|string|max:100',
        ]);

        $dueAt = null;
        if (!empty($this->formDueDate)) {
            $timeStr = !empty($this->formDueTime) ? $this->formDueTime : '17:00';
            try {
                $dueAt = Carbon::createFromFormat('Y-m-d H:i', "{$this->formDueDate} {$timeStr}");
            } catch (\Throwable $e) {
                $dueAt = Carbon::parse($this->formDueDate);
            }
        }

        $contactId = null;
        if ($this->formConversationId) {
            $conv = Conversation::find($this->formConversationId);
            $contactId = $conv?->contact_id;
        }

        if ($this->editingTaskId) {
            $task = Task::find($this->editingTaskId);
            if (!$task) return;

            $task->update([
                'title'           => $this->formTitle,
                'description'     => $this->formDescription ?: null,
                'priority'        => $this->formPriority,
                'status'          => $this->formStatus,
                'type'            => $this->formType,
                'due_at'          => $dueAt,
                'assigned_to'     => $this->formAssignedTo ?: null,
                'conversation_id' => $this->formConversationId ?: null,
                'contact_id'      => $contactId,
                'subtasks'        => !empty($this->formSubtasks) ? $this->formSubtasks : null,
                'completed_at'    => $this->formStatus === 'completed' ? ($task->completed_at ?? now()) : null,
                'completed_by'    => $this->formStatus === 'completed' ? ($task->completed_by ?? Auth::id()) : null,
            ]);

            $msg = "Task updated successfully!";
        } else {
            $task = Task::create([
                'title'           => $this->formTitle,
                'description'     => $this->formDescription ?: null,
                'priority'        => $this->formPriority,
                'status'          => $this->formStatus,
                'type'            => $this->formType,
                'due_at'          => $dueAt,
                'created_by'      => Auth::id(),
                'assigned_to'     => $this->formAssignedTo ?: Auth::id(),
                'conversation_id' => $this->formConversationId ?: null,
                'contact_id'      => $contactId,
                'subtasks'        => !empty($this->formSubtasks) ? $this->formSubtasks : null,
                'completed_at'    => $this->formStatus === 'completed' ? now() : null,
                'completed_by'    => $this->formStatus === 'completed' ? Auth::id() : null,
            ]);

            $msg = "New task created successfully!";
        }

        $this->bustTaskCaches($task);
        $this->dispatch('toast', type: 'success', message: $msg, title: 'Task Saved');
        $this->dispatch('task-saved');
        $this->js("window.Toast?.success ? window.Toast.success(" . json_encode($msg) . ", { title: 'Task Saved' }) : null");

        $this->closeModal();
    }

    private function bustTaskCaches(Task $task): void
    {
        Cache::forget('my_tasks_count_' . Auth::id());
        if ($task->assigned_to) {
            Cache::forget('my_tasks_count_' . $task->assigned_to);
        }
        if ($task->conversation_id) {
            Cache::forget('chat_tasks_' . $task->conversation_id);
        }
    }

    /* ─────────────────────────────────────────────────────────────
     |  Render Query & Statistics
     |──────────────────────────────────────────────────────────── */

    public function render()
    {
        $userId = Auth::id();

        $query = Task::query()->with([
            'conversation.contact',
            'contact',
            'creator:id,name',
            'assignedUser:id,name',
        ]);

        // Search Filter
        if (!empty($this->search)) {
            $s = trim($this->search);
            $query->where(function ($q) use ($s) {
                $q->where('title', 'like', "%{$s}%")
                  ->orWhere('description', 'like', "%{$s}%")
                  ->orWhereHas('contact', function ($cq) use ($s) {
                      $cq->where('name', 'like', "%{$s}%")
                         ->orWhere('phone', 'like', "%{$s}%");
                  });
            });
        }

        // Status Filter
        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        // Priority Filter
        if ($this->priorityFilter !== 'all') {
            $query->where('priority', $this->priorityFilter);
        }

        // Assignee Filter
        if ($this->assigneeFilter === 'me') {
            $query->where('assigned_to', $userId);
        } elseif ($this->assigneeFilter === 'unassigned') {
            $query->whereNull('assigned_to');
        } elseif ($this->assigneeFilter !== 'all') {
            $query->where('assigned_to', (int)$this->assigneeFilter);
        }

        // Due Date Filter
        $now = Carbon::now();
        if ($this->dueFilter === 'today') {
            $query->whereDate('due_at', Carbon::today())
                  ->whereNotIn('status', ['completed', 'cancelled']);
        } elseif ($this->dueFilter === 'overdue') {
            $query->where('due_at', '<', $now)
                  ->whereNotIn('status', ['completed', 'cancelled']);
        } elseif ($this->dueFilter === 'upcoming') {
            $query->where('due_at', '>=', $now)
                  ->whereNotIn('status', ['completed', 'cancelled']);
        }

        // Calculate KPI Statistics
        $stats = [
            'total'       => Task::count(),
            'my_tasks'    => Task::where('assigned_to', $userId)->whereNotIn('status', ['completed', 'cancelled'])->count(),
            'due_today'   => Task::whereDate('due_at', Carbon::today())->whereNotIn('status', ['completed', 'cancelled'])->count(),
            'overdue'     => Task::where('due_at', '<', $now)->whereNotIn('status', ['completed', 'cancelled'])->count(),
            'completed'   => Task::where('status', 'completed')->count(),
            'in_progress' => Task::where('status', 'in_progress')->count(),
        ];

        // Ordering: Overdue and Due Today first, then by priority, then creation
        $tasks = $query->orderByRaw("
            CASE 
                WHEN status = 'completed' THEN 3
                WHEN status = 'cancelled' THEN 4
                WHEN due_at IS NOT NULL AND due_at < NOW() THEN 1
                ELSE 2
            END ASC
        ")->orderBy('due_at', 'asc')->paginate(16);

        $agents = User::orderBy('name')->get(['id', 'name']);
        $recentConversations = Conversation::with('contact:id,name,phone')
            ->orderByDesc('updated_at')
            ->limit(30)
            ->get(['id', 'contact_id', 'group_name', 'is_group']);

        return view('livewire.task-manager', [
            'tasks'               => $tasks,
            'stats'               => $stats,
            'agents'              => $agents,
            'recentConversations' => $recentConversations,
        ])->layout('layouts.whatsapp');
    }
}
