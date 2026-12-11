@if($showTemplatePickerModal)
    <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/60 backdrop-blur-sm sm:p-4 animate-fade-in"
         x-data x-on:keydown.escape.window="$wire.closeTemplatePicker()">

        <div class="bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl w-full max-w-full sm:max-w-4xl h-[90dvh] sm:h-[85vh] flex flex-col overflow-hidden transform transition-all duration-300 scale-100"
             @click.stop>

            {{-- Header --}}
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0 bg-gray-50/50">
                <div>
                    <h2 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2" />
                        </svg>
                        WhatsApp Templates
                    </h2>
                    <p class="text-xs text-gray-500 mt-0.5">Select and configure an approved template to send to the customer.</p>
                </div>
                <button wire:click="closeTemplatePicker"
                        class="w-9 h-9 flex items-center justify-center rounded-full hover:bg-gray-200 text-gray-400 hover:text-gray-600 transition-all">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            {{-- 2-Column Content --}}
            <div class="flex-1 flex overflow-hidden">
                
                {{-- Left Column: Search & List --}}
                <div class="w-1/2 border-r border-gray-100 flex flex-col bg-gray-50/30 overflow-hidden">
                    {{-- Search Input --}}
                    <div class="p-4 border-b border-gray-100 flex-shrink-0">
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                            </span>
                            <input wire:model.live="templateSearch"
                                   type="text"
                                   placeholder="Search templates by name..."
                                   class="w-full text-sm pl-9 pr-4 py-2.5 bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500 transition-all">
                        </div>
                    </div>

                    {{-- Template List --}}
                    <div class="flex-1 overflow-y-auto p-4 space-y-3">
                        @php
                            $query = \App\Models\WhatsappTemplate::query()->orderBy('display_name');
                            if (trim($templateSearch) !== '') {
                                $query->where(function($q) {
                                    $q->where('name', 'like', '%' . $this->templateSearch . '%')
                                      ->orWhere('display_name', 'like', '%' . $this->templateSearch . '%')
                                      ->orWhere('body', 'like', '%' . $this->templateSearch . '%');
                                });
                            }
                            $approvedTemplates = $query->get();
                        @endphp

                        @if($approvedTemplates->isEmpty())
                            <div class="flex flex-col items-center justify-center py-20 text-center px-4">
                                <svg class="w-12 h-12 text-gray-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                          d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <p class="text-sm font-semibold text-gray-600">No templates found</p>
                                <p class="text-xs text-gray-400 mt-1">Make sure you have templates created in Templates Manager.</p>
                            </div>
                        @else
                            @foreach($approvedTemplates as $tmpl)
                                <button wire:click="selectTemplateForChat({{ $tmpl->id }})"
                                        class="w-full text-left p-4 rounded-2xl border transition-all flex flex-col gap-2 group {{ $templatePickerTemplateId === $tmpl->id ? 'bg-green-50 border-green-400 shadow-sm' : 'bg-white border-gray-200 hover:border-green-300 hover:bg-gray-50' }}">
                                    <div class="flex items-center justify-between w-full">
                                        <h4 class="text-sm font-bold text-gray-900 group-hover:text-green-700 transition-colors truncate flex-1 pr-2">
                                            {{ $tmpl->display_name ?: $tmpl->name }}
                                        </h4>
                                        <span class="text-[10px] px-2 py-0.5 rounded-full font-bold uppercase tracking-wider
                                                     {{ $tmpl->category === 'MARKETING' ? 'bg-purple-100 text-purple-700' : ($tmpl->category === 'UTILITY' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-700') }}">
                                            {{ $tmpl->category }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-gray-500 line-clamp-2 leading-relaxed">
                                        {{ strip_tags($tmpl->body) }}
                                    </p>
                                </button>
                            @endforeach
                        @endif
                    </div>
                </div>

                {{-- Right Column: Live Preview & Configurations --}}
                <div class="w-1/2 flex flex-col bg-white overflow-y-auto">
                    @if($templatePickerTemplateId)
                        @php
                            $selectedTpl = $approvedTemplates->firstWhere('id', $templatePickerTemplateId);
                        @endphp

                        @if($selectedTpl)
                            <div class="p-6 space-y-6 flex-1 flex flex-col justify-between">
                                <div class="space-y-6">
                                    {{-- Selected Header Info --}}
                                    <div class="border-b border-gray-100 pb-4">
                                        <span class="text-[10px] font-bold text-green-600 uppercase tracking-widest">Selected Template</span>
                                        <h3 class="text-base font-bold text-gray-900 mt-1">{{ $selectedTpl->display_name }}</h3>
                                    </div>

                                    {{-- Media Header URL Input --}}
                                    @if(!empty($selectedTpl->header) && in_array($selectedTpl->header['type'] ?? '', ['image', 'video', 'document']))
                                        <div class="space-y-2">
                                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">
                                                Header {{ ucfirst($selectedTpl->header['type']) }} URL <span class="text-red-500">*</span>
                                            </label>
                                            <input wire:model.live="templatePickerHeaderUrl"
                                                   type="url"
                                                   placeholder="https://example.com/media.{{ $selectedTpl->header['type'] === 'image' ? 'jpg' : ($selectedTpl->header['type'] === 'video' ? 'mp4' : 'pdf') }}"
                                                   class="w-full text-sm border border-gray-200 rounded-xl px-4 py-2.5 focus:outline-none focus:ring-2 focus:ring-green-500 transition-all">
                                        </div>
                                    @endif

                                    {{-- Variable Inputs Form --}}
                                    @if($selectedTpl->getVariableCount() > 0)
                                        <div class="space-y-4">
                                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">Variables Mapping</label>
                                            <div class="bg-gray-50 rounded-2xl p-4 space-y-3">
                                                @foreach($templatePickerVariables as $idx => $val)
                                                    @php $varLabel = '{{' . ($idx + 1) . '}}'; @endphp
                                                    <div class="space-y-1">
                                                        <label class="flex items-center justify-between text-xs font-medium text-gray-600">
                                                            <span>Placeholder {{ $varLabel }}</span>
                                                            @if(!empty($selectedTpl->body_examples[$idx]))
                                                                <span class="text-gray-400 font-normal italic">Example: {{ $selectedTpl->body_examples[$idx] }}</span>
                                                            @endif
                                                        </label>
                                                        <input wire:model.live="templatePickerVariables.{{ $idx }}"
                                                               type="text"
                                                               placeholder="Enter value for {{ $varLabel }}"
                                                               class="w-full text-sm border border-gray-200 rounded-xl px-3 py-2 bg-white focus:outline-none focus:ring-2 focus:ring-green-500 transition-all">
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    {{-- Live Preview Section --}}
                                    <div class="space-y-2">
                                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">Live Preview</label>
                                        <div class="bg-[#efeae2] rounded-2xl p-4 flex justify-center items-center relative overflow-hidden"
                                             style="background-image: url('https://user-images.githubusercontent.com/15075759/28719144-86dc0f70-73b1-11e7-911d-60d70fcded21.png'); background-size: contain;">
                                            
                                            {{-- Chat Bubble --}}
                                            <div class="bg-white rounded-xl shadow-md max-w-md w-full p-4.5 space-y-2 border-t-[3px] border-green-500 relative">
                                                {{-- Header Section --}}
                                                @if(!empty($selectedTpl->header))
                                                    @if($selectedTpl->header['type'] === 'text')
                                                        <div class="text-sm font-bold text-gray-900 border-b border-gray-50 pb-1">
                                                            {{ $selectedTpl->header['text'] }}
                                                        </div>
                                                    @else
                                                        {{-- Media header preview --}}
                                                        <div class="mb-2 bg-gray-100 rounded-lg h-28 flex items-center justify-center text-gray-400 text-xs font-medium border border-gray-200/50">
                                                            @if($templatePickerHeaderUrl)
                                                                @if($selectedTpl->header['type'] === 'image')
                                                                    <img src="{{ $templatePickerHeaderUrl }}" class="w-full h-full object-cover rounded-lg" onerror="this.style.display='none'">
                                                                @elseif($selectedTpl->header['type'] === 'video')
                                                                    <video src="{{ $templatePickerHeaderUrl }}" class="w-full h-full object-cover rounded-lg"></video>
                                                                @else
                                                                    <span class="flex items-center gap-1.5 text-gray-600">
                                                                        ? PDF Document Loaded
                                                                    </span>
                                                                @endif
                                                            @else
                                                                <span class="flex items-center gap-1.5">
                                                                    ? [{{ strtoupper($selectedTpl->header['type']) }} PREVIEW]
                                                                </span>
                                                            @endif
                                                        </div>
                                                    @endif
                                                @endif

                                                {{-- Body Section --}}
                                                <div class="text-sm text-gray-800 whitespace-pre-line leading-relaxed">
                                                    {!! $selectedTpl->getPreviewBody($templatePickerVariables) !!}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Action buttons --}}
                                <div class="flex items-center justify-end gap-2.5 pt-6 border-t border-gray-100 mt-8 flex-shrink-0">
                                    <button wire:click="closeTemplatePicker"
                                            class="px-4 py-2.5 text-xs text-gray-500 hover:text-gray-800 transition-colors font-semibold hover:bg-gray-100 rounded-xl cursor-pointer">
                                        Cancel
                                    </button>
                                    <button wire:click="insertTemplateIntoComposer({{ $selectedTpl->id }})"
                                            type="button"
                                            class="flex items-center gap-1.5 px-4 py-2.5 text-xs bg-gray-100 hover:bg-gray-200 text-gray-800 rounded-xl transition-all font-bold cursor-pointer">
                                        <svg class="w-4 h-4 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                        Insert into Composer
                                    </button>
                                    <button wire:click="sendApprovedTemplate"
                                            wire:loading.attr="disabled"
                                            class="flex items-center gap-2 px-5 py-2.5 text-xs bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl disabled:opacity-50 transition-all font-bold shadow-md shadow-emerald-600/10 cursor-pointer">
                                        <span wire:loading.remove wire:target="sendApprovedTemplate" class="flex items-center gap-1.5">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                            </svg>
                                            Send Immediately
                                        </span>
                                        <span wire:loading wire:target="sendApprovedTemplate" class="flex items-center gap-1.5">
                                            <svg class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                                            </svg>
                                            Sending...
                                        </span>
                                    </button>
                                </div>
                            </div>
                        @endif
                    @else
                        {{-- Empty State Right Side --}}
                        <div class="flex-1 flex flex-col items-center justify-center p-6 text-center text-gray-400 bg-gray-50/10">
                            <svg class="w-16 h-16 text-gray-200 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5M7.188 2.239l.777 2.897M5.136 7.965l-2.898-.777M13.95 4.05l-2.122 2.122m-5.657 5.656l-2.12 2.122" />
                            </svg>
                            <h4 class="text-sm font-semibold text-gray-700">No template selected</h4>
                            <p class="text-xs text-gray-400 mt-1 max-w-xs">Select an approved template from the list on the left to configure and preview it.</p>
                        </div>
                    @endif
                </div>

            </div>

        </div>
    </div>
@endif