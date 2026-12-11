<div class="flex-1 flex flex-col h-full bg-[#f0f2f5] overflow-hidden"
     x-data="{
         modalOpen: @entangle('showModal'),
         taskBanner: {
             show: false,
             title: '',
             status: '',
             message: '',
             timer: null
         },
         triggerTaskBanner(detail) {
             const data = Array.isArray(detail) ? (detail[0] || {}) : (detail || {});
             this.taskBanner.title = data.title || '';
             this.taskBanner.status = data.status || 'todo';
             this.taskBanner.message = data.message || 'Task updated successfully';
             this.taskBanner.show = true;
             
             if (this.taskBanner.timer) clearTimeout(this.taskBanner.timer);
             this.taskBanner.timer = setTimeout(() => {
                 this.taskBanner.show = false;
             }, 4500);
         }
     }"
     @task-status-updated.window="triggerTaskBanner($event.detail)"
     @task-saved.window="modalOpen = false">

    {{-- Floating Success Popup Banner --}}
    <div x-cloak
         x-show="taskBanner.show"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 -translate-y-4 scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
         x-transition:leave-end="opacity-0 -translate-y-2 scale-95"
         class="fixed top-5 left-1/2 -translate-x-1/2 z-[10000] flex items-center shadow-2xl rounded-2xl border backdrop-blur-md px-5 py-3.5 gap-3.5 max-w-md w-full bg-white/95 border-emerald-300 shadow-emerald-500/20">
        
        <div class="w-10 h-10 rounded-xl flex items-center justify-center flex-shrink-0 text-white font-bold bg-gradient-to-tr from-emerald-500 to-teal-600 shadow-xs">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
            </svg>
        </div>

        <div class="flex-1 min-w-0">
            <div class="flex items-center gap-2 mb-0.5">
                <span class="text-xs font-bold text-gray-900">✓ Task Action</span>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300"
                      x-text="taskBanner.status ? taskBanner.status.toUpperCase() : 'UPDATED'"></span>
            </div>
            <p class="text-xs font-semibold text-gray-700 truncate" x-text="taskBanner.message"></p>
        </div>

        <button type="button" @click="taskBanner.show = false" class="p-1.5 rounded-lg hover:bg-gray-100 text-gray-400 hover:text-gray-600">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    {{-- Top Header --}}
    <header class="bg-white border-b border-gray-200 px-6 py-4 flex-shrink-0">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-emerald-600 to-teal-700 flex items-center justify-center text-white shadow-md shadow-emerald-500/20">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                </div>
                <div>
                    <h1 class="text-xl font-bold text-gray-900 tracking-tight flex items-center gap-2">
                        <span>Tasks & Follow-ups</span>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200/80">
                            {{ auth()->user()->hasRole('Super Admin') ? 'Super Admin' : 'Team Member' }}
                        </span>
                    </h1>
                    <p class="text-xs text-gray-500">Track client reminders, follow-up calls, quotations, and team action items</p>
                </div>
            </div>

            <div class="flex items-center gap-2.5">
                <button type="button"
                        @click="modalOpen = true; $wire.openCreateModal()"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white shadow-sm shadow-emerald-500/20 transition-all cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>+ New Task</span>
                </button>

                <a href="{{ route('chat') }}"
                   class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-semibold bg-gray-100 hover:bg-gray-200 text-gray-700 transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                    </svg>
                    <span>Open Live Inbox</span>
                </a>
            </div>
        </div>

        {{-- KPI Cards Row --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mt-5">
            {{-- Total Active Tasks --}}
            <button type="button"
                    wire:click="setDueFilter('all'); setStatusFilter('all'); setAssigneeFilter('all')"
                    class="text-left bg-gray-50/80 hover:bg-white rounded-xl p-3 border border-gray-200/80 transition-all shadow-2xs">
                <div class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider mb-1">Total Tasks</div>
                <div class="text-2xl font-black text-gray-900">{{ number_format($stats['total']) }}</div>
                <div class="text-[10px] text-gray-400 mt-0.5">All action items</div>
            </button>

            {{-- Assigned to Me (Highlight) --}}
            <button type="button"
                    wire:click="setAssigneeFilter('{{ $assigneeFilter === 'me' ? 'all' : 'me' }}')"
                    class="text-left rounded-xl p-3 border transition-all shadow-2xs relative overflow-hidden {{ $assigneeFilter === 'me' ? 'bg-indigo-600 text-white border-indigo-700 ring-2 ring-indigo-500/40 shadow-indigo-500/25' : 'bg-gradient-to-br from-indigo-50 to-indigo-100/60 hover:from-indigo-100 border-indigo-200 text-indigo-900' }}">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider {{ $assigneeFilter === 'me' ? 'text-indigo-100' : 'text-indigo-700' }}">My Tasks</span>
                    @if($stats['my_tasks'] > 0)
                        <span class="w-2.5 h-2.5 rounded-full {{ $assigneeFilter === 'me' ? 'bg-white' : 'bg-indigo-600 animate-ping' }}"></span>
                    @endif
                </div>
                <div class="text-2xl font-black {{ $assigneeFilter === 'me' ? 'text-white' : 'text-indigo-900' }}">{{ number_format($stats['my_tasks']) }}</div>
                <div class="text-[10px] font-medium mt-0.5 {{ $assigneeFilter === 'me' ? 'text-indigo-200' : 'text-indigo-600' }}">Pending for you</div>
            </button>

            {{-- Due Today --}}
            <button type="button"
                    wire:click="setDueFilter('{{ $dueFilter === 'today' ? 'all' : 'today' }}')"
                    class="text-left rounded-xl p-3 border transition-all shadow-2xs {{ $dueFilter === 'today' ? 'bg-amber-500 text-white border-amber-600 ring-2 ring-amber-400/40' : 'bg-amber-50 hover:bg-amber-100/70 border-amber-200 text-amber-900' }}">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider {{ $dueFilter === 'today' ? 'text-amber-100' : 'text-amber-700' }}">Due Today</span>
                    @if($stats['due_today'] > 0)
                        <span class="w-2 h-2 rounded-full {{ $dueFilter === 'today' ? 'bg-white' : 'bg-amber-500 animate-pulse' }}"></span>
                    @endif
                </div>
                <div class="text-2xl font-black {{ $dueFilter === 'today' ? 'text-white' : 'text-amber-800' }}">{{ number_format($stats['due_today']) }}</div>
                <div class="text-[10px] mt-0.5 {{ $dueFilter === 'today' ? 'text-amber-100' : 'text-amber-600' }}">Follow-ups today</div>
            </button>

            {{-- Overdue --}}
            <button type="button"
                    wire:click="setDueFilter('{{ $dueFilter === 'overdue' ? 'all' : 'overdue' }}')"
                    class="text-left rounded-xl p-3 border transition-all shadow-2xs {{ $dueFilter === 'overdue' ? 'bg-rose-600 text-white border-rose-700 ring-2 ring-rose-500/40' : 'bg-rose-50 hover:bg-rose-100/70 border-rose-200 text-rose-900' }}">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider {{ $dueFilter === 'overdue' ? 'text-rose-100' : 'text-rose-700' }}">Overdue</span>
                    @if($stats['overdue'] > 0)
                        <span class="w-2 h-2 rounded-full {{ $dueFilter === 'overdue' ? 'bg-white' : 'bg-rose-600 animate-ping' }}"></span>
                    @endif
                </div>
                <div class="text-2xl font-black {{ $dueFilter === 'overdue' ? 'text-white' : 'text-rose-700' }}">{{ number_format($stats['overdue']) }}</div>
                <div class="text-[10px] mt-0.5 {{ $dueFilter === 'overdue' ? 'text-rose-100' : 'text-rose-500' }}">Attention needed</div>
            </button>

            {{-- In Progress --}}
            <button type="button"
                    wire:click="setStatusFilter('{{ $statusFilter === 'in_progress' ? 'all' : 'in_progress' }}')"
                    class="text-left rounded-xl p-3 border transition-all shadow-2xs {{ $statusFilter === 'in_progress' ? 'bg-purple-600 text-white border-purple-700 ring-2 ring-purple-500/40' : 'bg-purple-50 hover:bg-purple-100/70 border-purple-200 text-purple-900' }}">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider {{ $statusFilter === 'in_progress' ? 'text-purple-100' : 'text-purple-700' }}">In Progress</span>
                    <span class="w-2 h-2 rounded-full bg-purple-500"></span>
                </div>
                <div class="text-2xl font-black {{ $statusFilter === 'in_progress' ? 'text-white' : 'text-purple-800' }}">{{ number_format($stats['in_progress']) }}</div>
                <div class="text-[10px] mt-0.5 {{ $statusFilter === 'in_progress' ? 'text-purple-100' : 'text-purple-600' }}">Actively working</div>
            </button>

            {{-- Completed --}}
            <button type="button"
                    wire:click="setStatusFilter('{{ $statusFilter === 'completed' ? 'all' : 'completed' }}')"
                    class="text-left rounded-xl p-3 border transition-all shadow-2xs {{ $statusFilter === 'completed' ? 'bg-teal-600 text-white border-teal-700 ring-2 ring-teal-500/40' : 'bg-teal-50 hover:bg-teal-100/70 border-teal-200 text-teal-900' }}">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-[11px] font-bold uppercase tracking-wider {{ $statusFilter === 'completed' ? 'text-teal-100' : 'text-teal-700' }}">Done</span>
                    <span class="w-2 h-2 rounded-full bg-teal-500"></span>
                </div>
                <div class="text-2xl font-black {{ $statusFilter === 'completed' ? 'text-white' : 'text-teal-800' }}">{{ number_format($stats['completed']) }}</div>
                <div class="text-[10px] mt-0.5 {{ $statusFilter === 'completed' ? 'text-teal-100' : 'text-teal-600' }}">Finished tasks</div>
            </button>
        </div>
    </header>

    {{-- Filter Toolbar --}}
    <div class="bg-white border-b border-gray-200 px-6 py-3 flex-shrink-0 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-[280px]">
            {{-- Search Bar --}}
            <div class="relative flex-1 max-w-sm">
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search tasks, client name, phone, notes..."
                       class="w-full pl-9 pr-4 py-2 text-xs rounded-xl border border-gray-300 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none bg-gray-50/50 hover:bg-white focus:bg-white transition-all" />
                <svg class="w-4 h-4 text-gray-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                @if($search)
                <button type="button" wire:click="$set('search', '')" class="absolute right-2.5 top-2.5 text-gray-400 hover:text-gray-600">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
                @endif
            </div>

            {{-- Due Date Quick Filters --}}
            <div class="inline-flex items-center rounded-xl bg-gray-100 p-1 border border-gray-200/80 text-xs font-semibold">
                <button type="button" wire:click="setDueFilter('all')"
                        class="px-3 py-1 rounded-lg transition-all {{ $dueFilter === 'all' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-600 hover:text-gray-900' }}">
                    All
                </button>
                <button type="button" wire:click="setDueFilter('today')"
                        class="px-3 py-1 rounded-lg transition-all flex items-center gap-1 {{ $dueFilter === 'today' ? 'bg-amber-500 text-white shadow-xs' : 'text-amber-700 hover:bg-amber-50' }}">
                    <span>Today</span>
                    @if($stats['due_today'] > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[9px] bg-white text-amber-800 font-bold">{{ $stats['due_today'] }}</span>
                    @endif
                </button>
                <button type="button" wire:click="setDueFilter('overdue')"
                        class="px-3 py-1 rounded-lg transition-all flex items-center gap-1 {{ $dueFilter === 'overdue' ? 'bg-rose-600 text-white shadow-xs' : 'text-rose-700 hover:bg-rose-50' }}">
                    <span>Overdue</span>
                    @if($stats['overdue'] > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[9px] bg-white text-rose-800 font-bold">{{ $stats['overdue'] }}</span>
                    @endif
                </button>
                <button type="button" wire:click="setDueFilter('upcoming')"
                        class="px-3 py-1 rounded-lg transition-all {{ $dueFilter === 'upcoming' ? 'bg-sky-600 text-white shadow-xs' : 'text-sky-700 hover:bg-sky-50' }}">
                    Upcoming
                </button>
            </div>
        </div>

        <div class="flex items-center gap-2.5">
            {{-- Assignee Filter --}}
            <select wire:model.live="assigneeFilter"
                    class="px-3 py-1.5 text-xs font-bold rounded-xl border border-gray-300 bg-white focus:border-emerald-500 outline-none text-gray-700">
                <option value="all">All Assignees</option>
                <option value="me">Assigned to Me ({{ $stats['my_tasks'] }})</option>
                <option value="unassigned">Unassigned</option>
                @foreach($agents as $agent)
                    <option value="{{ $agent->id }}">
                        {{ $agent->id === auth()->id() ? 'You (' . $agent->name . ')' : $agent->name }}
                    </option>
                @endforeach
            </select>

            {{-- Priority Filter --}}
            <select wire:model.live="priorityFilter"
                    class="px-3 py-1.5 text-xs font-medium rounded-xl border border-gray-300 bg-white focus:border-emerald-500 outline-none text-gray-700">
                <option value="all">All Priorities</option>
                <option value="urgent">🔴 Urgent</option>
                <option value="high">🟠 High</option>
                <option value="normal">🔵 Normal</option>
                <option value="low">🟢 Low</option>
            </select>

            {{-- Status Filter --}}
            <select wire:model.live="statusFilter"
                    class="px-3 py-1.5 text-xs font-medium rounded-xl border border-gray-300 bg-white focus:border-emerald-500 outline-none text-gray-700">
                <option value="all">All Statuses</option>
                <option value="todo">To Do</option>
                <option value="in_progress">In Progress</option>
                <option value="completed">Completed</option>
            </select>

            {{-- View Mode Switcher (List vs Kanban) --}}
            <div class="inline-flex items-center rounded-xl bg-gray-100 p-1 border border-gray-200 text-xs font-bold">
                <button type="button"
                        wire:click="setViewMode('list')"
                        title="Checklist View"
                        class="p-1.5 rounded-lg transition-all {{ $viewMode === 'list' ? 'bg-white text-emerald-700 shadow-xs' : 'text-gray-500 hover:text-gray-900' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                </button>
                <button type="button"
                        wire:click="setViewMode('kanban')"
                        title="Kanban Board View"
                        class="p-1.5 rounded-lg transition-all {{ $viewMode === 'kanban' ? 'bg-white text-emerald-700 shadow-xs' : 'text-gray-500 hover:text-gray-900' }}">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/></svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Main Workspace Content --}}
    <div class="flex-1 overflow-y-auto p-6">
        @if($viewMode === 'list')
            {{-- ──────────────── Checklist List View ──────────────── --}}
            <div class="bg-white rounded-2xl shadow-xs border border-gray-200 overflow-hidden">
                @if($tasks->count() > 0)
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-50/80 border-b border-gray-200 text-[11px] font-bold text-gray-500 uppercase tracking-wider select-none">
                                <th class="py-3.5 px-4 w-12 text-center">Done</th>
                                <th class="py-3.5 px-4">Task Details</th>
                                <th class="py-3.5 px-4">Related WhatsApp Chat</th>
                                <th class="py-3.5 px-4">Due Date & Reminder</th>
                                <th class="py-3.5 px-4 text-center">Priority</th>
                                <th class="py-3.5 px-4">Status</th>
                                <th class="py-3.5 px-4">Assigned To</th>
                                <th class="py-3.5 px-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            @foreach($tasks as $task)
                            @php
                                $isMyTask = ($task->assigned_to === auth()->id());
                                $isDone = ($task->status === 'completed');
                            @endphp
                            <tr class="transition-all group relative {{ $isDone ? 'bg-gray-50/60 opacity-70' : ($isMyTask ? 'bg-emerald-50/30 hover:bg-emerald-50/60 border-l-4 border-l-emerald-600' : 'hover:bg-slate-50/70 border-l-4 border-l-transparent') }}">
                                
                                {{-- Quick Checkbox Toggle --}}
                                <td class="py-3.5 px-4 text-center">
                                    <button type="button"
                                            wire:click="toggleTaskComplete({{ $task->id }})"
                                            class="w-5 h-5 rounded-lg border-2 flex items-center justify-center transition-all cursor-pointer {{ $isDone ? 'bg-emerald-600 border-emerald-600 text-white shadow-xs' : 'border-gray-300 hover:border-emerald-500 bg-white' }}"
                                            title="{{ $isDone ? 'Mark as Incomplete' : 'Mark as Done' }}">
                                        @if($isDone)
                                            <svg class="w-3.5 h-3.5 stroke-white" fill="none" viewBox="0 0 24 24" stroke-width="3">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                            </svg>
                                        @endif
                                    </button>
                                </td>

                                {{-- Task Title & Type --}}
                                <td class="py-3.5 px-4 max-w-sm">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-gray-100 text-gray-700 border border-gray-200">
                                            {{ $task->type }}
                                        </span>
                                        <span class="font-bold text-xs text-gray-900 {{ $isDone ? 'line-through text-gray-400' : '' }}">
                                            {{ $task->title }}
                                        </span>
                                    </div>
                                    @if($task->description)
                                        <p class="text-[11px] text-gray-500 line-clamp-1 mt-0.5">{{ $task->description }}</p>
                                    @endif

                                    {{-- Subtasks Mini Progress --}}
                                    @if($task->total_subtasks_count > 0)
                                    <div class="flex items-center gap-2 mt-1.5">
                                        <div class="w-20 bg-gray-200 h-1.5 rounded-full overflow-hidden">
                                            <div class="bg-emerald-500 h-full rounded-full transition-all"
                                                 style="width: {{ ($task->completed_subtasks_count / $task->total_subtasks_count) * 100 }}%"></div>
                                        </div>
                                        <span class="text-[10px] text-gray-500 font-semibold">
                                            {{ $task->completed_subtasks_count }}/{{ $task->total_subtasks_count }} subtasks
                                        </span>
                                    </div>
                                    @endif
                                </td>

                                {{-- Related WhatsApp Chat --}}
                                <td class="py-3.5 px-4">
                                    @if($task->conversation)
                                    <div class="flex items-center gap-2">
                                        <a href="{{ route('chat', ['conversation' => $task->conversation_id]) }}"
                                           class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700 hover:text-emerald-900 bg-emerald-50/80 hover:bg-emerald-100 px-2 py-1 rounded-lg border border-emerald-200/80 transition-colors">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                            <span class="truncate max-w-[130px]">{{ $task->conversation->contact?->name ?: ($task->conversation->group_name ?: 'Chat #' . $task->conversation_id) }}</span>
                                        </a>
                                    </div>
                                    @else
                                    <span class="text-xs text-gray-400 italic">Standalone Task</span>
                                    @endif
                                </td>

                                {{-- Due Date & Overdue Highlight --}}
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    @if($task->due_at)
                                        <div class="flex items-center gap-1.5">
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold border {{ $task->is_overdue ? 'bg-rose-100 text-rose-800 border-rose-300' : ($task->is_due_today ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-gray-50 text-gray-700 border-gray-200') }}">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                <span>{{ $task->formatted_due }}</span>
                                            </span>
                                            @if($task->is_overdue)
                                                <span class="text-[10px] font-black text-rose-600 uppercase tracking-wider animate-pulse">Overdue</span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-xs text-gray-400">No deadline</span>
                                    @endif
                                </td>

                                {{-- Priority --}}
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold border shadow-2xs {{ $task->priority_badge_classes }}">
                                        <span class="w-2 h-2 rounded-full {{ $task->priority_dot_color }}"></span>
                                        <span class="capitalize">{{ $task->priority }}</span>
                                    </span>
                                </td>

                                {{-- Status Dropdown --}}
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <select wire:change="updateTaskStatus({{ $task->id }}, $event.target.value)"
                                            class="px-2.5 py-1 rounded-full text-xs font-bold border outline-none cursor-pointer transition-all {{ $task->status_badge_classes }}">
                                        <option value="todo" {{ $task->status === 'todo' ? 'selected' : '' }}>● To Do</option>
                                        <option value="in_progress" {{ $task->status === 'in_progress' ? 'selected' : '' }}>⚡ In Progress</option>
                                        <option value="completed" {{ $task->status === 'completed' ? 'selected' : '' }}>✓ Completed</option>
                                        <option value="cancelled" {{ $task->status === 'cancelled' ? 'selected' : '' }}>✕ Cancelled</option>
                                    </select>
                                </td>

                                {{-- Assigned To --}}
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <select wire:change="updateTaskAssignee({{ $task->id }}, $event.target.value)"
                                                class="text-xs font-semibold py-1 px-2.5 rounded-lg border outline-none cursor-pointer transition-all {{ $isMyTask ? 'bg-emerald-600 text-white border-emerald-700 shadow-2xs font-bold' : 'bg-gray-50 hover:bg-white text-gray-700 border-gray-200' }}">
                                            <option value="" class="text-gray-500 bg-white">Unassigned</option>
                                            @foreach($agents as $agent)
                                                <option value="{{ $agent->id }}" class="text-gray-900 bg-white" {{ $task->assigned_to === $agent->id ? 'selected' : '' }}>
                                                    {{ $agent->id === auth()->id() ? 'You (' . $agent->name . ')' : $agent->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        @if($isMyTask)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-300 shadow-2xs">
                                                YOU
                                            </span>
                                        @endif
                                    </div>
                                </td>

                                {{-- Actions --}}
                                <td class="py-3.5 px-4 whitespace-nowrap text-right text-xs">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                                wire:click="openEditModal({{ $task->id }})"
                                                title="Edit Task"
                                                class="p-1.5 rounded-lg hover:bg-gray-100 text-gray-500 hover:text-gray-800 transition-colors">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                        <button type="button"
                                                wire:click="deleteTask({{ $task->id }})"
                                                wire:confirm="Are you sure you want to delete this task?"
                                                title="Delete Task"
                                                class="p-1.5 rounded-lg hover:bg-red-50 text-gray-400 hover:text-red-600 transition-colors">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Pagination --}}
                <div class="px-6 py-4 border-t border-gray-200">
                    {{ $tasks->links() }}
                </div>
                @else
                <div class="py-16 text-center">
                    <div class="w-16 h-16 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3 shadow-xs">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                    </div>
                    <h3 class="text-base font-bold text-gray-900">No tasks found</h3>
                    <p class="text-xs text-gray-500 mt-1 max-w-sm mx-auto">Create a new follow-up or to-do action item to keep your client communication organized.</p>
                    <button type="button"
                            @click="modalOpen = true; $wire.openCreateModal()"
                            class="mt-4 inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 text-white rounded-xl text-xs font-bold hover:bg-emerald-700 shadow-sm transition-all cursor-pointer">
                        <span>+ Create Your First Task</span>
                    </button>
                </div>
                @endif
            </div>
        @else
            {{-- ──────────────── Kanban Board View ──────────────── --}}
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 h-full items-start">
                @php
                    $columns = [
                        'todo'        => ['label' => 'To Do', 'color' => 'blue', 'icon' => '●'],
                        'in_progress' => ['label' => 'In Progress', 'color' => 'purple', 'icon' => '⚡'],
                        'completed'   => ['label' => 'Completed', 'color' => 'emerald', 'icon' => '✓'],
                    ];
                @endphp

                @foreach($columns as $colKey => $colMeta)
                @php
                    $colTasks = $tasks->filter(fn($t) => $t->status === $colKey);
                @endphp
                <div class="bg-gray-100/80 rounded-2xl p-4 border border-gray-200/90 flex flex-col max-h-[calc(100vh-250px)]">
                    <div class="flex items-center justify-between mb-3 px-1">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-sm text-gray-800">{{ $colMeta['label'] }}</span>
                            <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-white text-gray-600 border border-gray-200 shadow-2xs">
                                {{ $colTasks->count() }}
                            </span>
                        </div>
                    </div>

                    <div class="space-y-3 overflow-y-auto pr-1 flex-1">
                        @forelse($colTasks as $task)
                        @php $isMyTask = ($task->assigned_to === auth()->id()); @endphp
                        <div class="p-3.5 bg-white rounded-xl border border-gray-200 hover:border-emerald-300 shadow-2xs transition-all {{ $isMyTask ? 'ring-1 ring-emerald-400/30' : '' }}">
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $task->priority_badge_classes }}">
                                    {{ $task->priority }}
                                </span>
                                @if($task->due_at)
                                <span class="inline-flex items-center gap-1 text-[10px] font-semibold {{ $task->is_overdue ? 'text-rose-600 font-bold' : ($task->is_due_today ? 'text-amber-600' : 'text-gray-400') }}">
                                    <svg class="w-3 h-3 text-current flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <span>{{ $task->formatted_due }}</span>
                                </span>
                                @endif
                            </div>

                            <h4 class="text-xs font-bold text-gray-900 mb-1 {{ $task->status === 'completed' ? 'line-through text-gray-400' : '' }}">
                                {{ $task->title }}
                            </h4>

                            @if($task->conversation)
                            <a href="{{ route('chat', ['conversation' => $task->conversation_id]) }}"
                               class="inline-flex items-center gap-1 text-[11px] text-emerald-700 hover:underline mb-2">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                <span class="truncate max-w-[180px]">{{ $task->conversation->contact?->name ?: 'Customer' }}</span>
                            </a>
                            @endif

                            <div class="flex items-center justify-between pt-2 border-t border-gray-100 text-[11px] text-gray-500">
                                <span class="inline-flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                    </svg>
                                    <span>{{ $isMyTask ? 'You' : ($task->assignedUser?->name ?: 'Unassigned') }}</span>
                                </span>
                                <div class="flex items-center gap-1">
                                    @if($colKey !== 'todo')
                                    <button type="button" wire:click="updateTaskStatus({{ $task->id }}, 'todo')" class="p-1 hover:bg-gray-100 rounded text-gray-400" title="Move to To Do">←</button>
                                    @endif
                                    @if($colKey !== 'completed')
                                    <button type="button" wire:click="updateTaskStatus({{ $task->id }}, 'completed')" class="p-1 hover:bg-emerald-50 rounded text-emerald-600 font-bold" title="Mark Done">✓</button>
                                    @endif
                                </div>
                            </div>
                        </div>
                        @empty
                        <div class="py-8 text-center text-xs text-gray-400 border border-dashed border-gray-200 rounded-xl">
                            No tasks in {{ $colMeta['label'] }}
                        </div>
                        @endforelse
                    </div>
                </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- ──────────────── Create / Edit Task Modal Drawer ──────────────── --}}
    <div x-show="modalOpen"
         x-cloak
         style="display: none;"
         class="fixed inset-0 z-[9999] overflow-hidden"
         @keydown.escape.window="if (modalOpen) { modalOpen = false; $wire.closeModal(); }">
        <div class="absolute inset-0 bg-black/40 backdrop-blur-xs transition-opacity"
             @click="modalOpen = false; $wire.closeModal()"></div>

        <div class="fixed inset-y-0 right-0 max-w-lg w-full bg-white shadow-2xl flex flex-col z-10"
             x-transition:enter="transition ease-out duration-150"
             x-transition:enter-start="translate-x-full"
             x-transition:enter-end="translate-x-0"
             x-transition:leave="transition ease-in duration-100"
             x-transition:leave-start="translate-x-0"
             x-transition:leave-end="translate-x-full">
            {{-- Modal Header --}}
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between bg-gradient-to-r from-emerald-50 to-teal-50">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-emerald-600 text-white flex items-center justify-center font-bold">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-gray-900">
                            {{ $editingTaskId ? 'Edit Action Task' : 'Create New Action Task' }}
                        </h3>
                        <p class="text-[11px] text-gray-500">Internal reminders, client follow-up calls, and to-do items</p>
                    </div>
                </div>

                <button type="button"
                        @click="modalOpen = false; $wire.closeModal()"
                        class="p-1 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            {{-- Modal Body Form --}}
            <div class="flex-1 overflow-y-auto p-6 space-y-4">
                {{-- Task Title --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                        Task Title <span class="text-rose-500">*</span>
                    </label>
                    <input type="text"
                           wire:model="formTitle"
                           placeholder="e.g. Call client at 4 PM regarding quotation discount"
                           class="w-full px-3.5 py-2 text-xs rounded-xl border border-gray-300 focus:border-emerald-500 outline-none font-medium" />
                    @error('formTitle') <span class="text-[11px] text-rose-500">{{ $message }}</span> @enderror
                </div>

                {{-- Task Type & Priority Row --}}
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Task Type</label>
                        <select wire:model="formType" class="w-full px-3 py-2 text-xs font-semibold rounded-xl border border-gray-300 bg-white outline-none focus:border-emerald-500">
                            <option value="Follow-up">📞 Follow-up Call</option>
                            <option value="Quotation">📄 Send Quotation</option>
                            <option value="Payment">💳 Payment Verification</option>
                            <option value="Meeting">🗓️ Client Meeting / Demo</option>
                            <option value="Delivery">📦 Delivery / Dispatch</option>
                            <option value="General">📝 General To-Do</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Priority</label>
                        <select wire:model="formPriority" class="w-full px-3 py-2 text-xs font-bold rounded-xl border border-gray-300 bg-white outline-none focus:border-emerald-500">
                            <option value="urgent">🔴 Urgent</option>
                            <option value="high">🟠 High Priority</option>
                            <option value="normal">🔵 Normal Priority</option>
                            <option value="low">🟢 Low Priority</option>
                        </select>
                    </div>
                </div>

                {{-- Due Date & Quick Presets --}}
                <div class="p-3.5 rounded-xl bg-gray-50 border border-gray-200">
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Due Date & Time</label>
                    
                    {{-- Quick Presets --}}
                    <div class="flex items-center gap-1.5 mb-2.5 flex-wrap">
                        <button type="button" wire:click="setDueDatePreset('today')" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-white hover:bg-gray-100 border border-gray-200 text-gray-700">Today</button>
                        <button type="button" wire:click="setDueDatePreset('tomorrow')" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-white hover:bg-gray-100 border border-gray-200 text-gray-700">Tomorrow</button>
                        <button type="button" wire:click="setDueDatePreset('this_friday')" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-white hover:bg-gray-100 border border-gray-200 text-gray-700">Friday</button>
                        <button type="button" wire:click="setDueDatePreset('next_monday')" class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-white hover:bg-gray-100 border border-gray-200 text-gray-700">Next Monday</button>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <input type="date" wire:model="formDueDate" class="w-full px-3 py-1.5 text-xs rounded-xl border border-gray-300 bg-white outline-none font-medium" />
                        <input type="time" wire:model="formDueTime" class="w-full px-3 py-1.5 text-xs rounded-xl border border-gray-300 bg-white outline-none font-medium" />
                    </div>
                </div>

                {{-- Assignee & Related Conversation --}}
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Assign To</label>
                        <select wire:model="formAssignedTo" class="w-full px-3 py-2 text-xs font-medium rounded-xl border border-gray-300 bg-white outline-none focus:border-emerald-500">
                            <option value="">Unassigned</option>
                            @foreach($agents as $agent)
                                <option value="{{ $agent->id }}">{{ $agent->id === auth()->id() ? 'You (' . $agent->name . ')' : $agent->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Link WhatsApp Chat</label>
                        <select wire:model="formConversationId" class="w-full px-3 py-2 text-xs font-medium rounded-xl border border-gray-300 bg-white outline-none focus:border-emerald-500">
                            <option value="">None (Standalone Task)</option>
                            @foreach($recentConversations as $rConv)
                                <option value="{{ $rConv->id }}">{{ $rConv->contact?->name ?: ($rConv->group_name ?: 'Chat #' . $rConv->id) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- Subtasks / Action Checklist --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">Action Checklist / Subtasks</label>
                    <div class="space-y-1.5 mb-2">
                        @foreach($formSubtasks as $subIndex => $subItem)
                        <div class="flex items-center gap-2 bg-gray-50 p-2 rounded-lg border border-gray-200">
                            <span class="text-xs font-medium text-gray-800 flex-1 truncate">{{ $subItem['title'] }}</span>
                            <button type="button" wire:click="removeSubtask({{ $subIndex }})" class="text-red-500 hover:text-red-700 text-xs">✕</button>
                        </div>
                        @endforeach
                    </div>

                    <div class="flex items-center gap-2">
                        <input type="text"
                               wire:model="newSubtaskInput"
                               wire:keydown.enter.prevent="addSubtask"
                               placeholder="Add checklist step (press Enter)..."
                               class="flex-1 px-3 py-1.5 text-xs rounded-xl border border-gray-300 outline-none" />
                        <button type="button" wire:click="addSubtask" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold">+ Add</button>
                    </div>
                </div>

                {{-- Description / Notes --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Internal Notes & Context</label>
                    <textarea wire:model="formDescription"
                              rows="3"
                              placeholder="Any specific instructions, quotation numbers, or customer notes..."
                              class="w-full px-3.5 py-2 text-xs rounded-xl border border-gray-300 focus:border-emerald-500 outline-none resize-none"></textarea>
                </div>
            </div>

            {{-- Modal Footer --}}
            <div class="px-6 py-3.5 bg-gray-50 border-t border-gray-200 flex items-center justify-between">
                <div>
                    @if($editingTaskId)
                    <button type="button"
                            wire:click="deleteTask({{ $editingTaskId }})"
                            wire:confirm="Are you sure you want to delete this task?"
                            class="px-3 py-1.5 text-xs text-red-600 hover:text-red-800 hover:bg-red-50 rounded-xl font-bold transition-colors">
                        Delete Task
                    </button>
                    @endif
                </div>

                <div class="flex items-center gap-2">
                    <button type="button"
                            @click="modalOpen = false; $wire.closeModal()"
                            class="px-4 py-2 text-xs font-semibold text-gray-600 hover:text-gray-900 rounded-xl hover:bg-gray-100 transition-colors">
                        Cancel
                    </button>
                    <button type="button"
                            wire:click="saveTask"
                            class="px-5 py-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white text-xs font-bold rounded-xl shadow-xs transition-colors">
                        {{ $editingTaskId ? 'Save Changes' : 'Create Task' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
