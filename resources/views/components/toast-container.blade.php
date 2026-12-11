{{--
    Toast Notification Container
    ────────────────────────────
    Drop this once inside your layout (whatsapp.blade.php / app.blade.php).
    Toasts are rendered and managed entirely by resources/js/toast.js.
    Alpine.js (already loaded via Livewire) drives visibility.
--}}
<div
    id="toast-stack"
    aria-live="assertive"
    aria-atomic="false"
    class="fixed top-5 right-5 z-[9999] flex flex-col items-end gap-3 pointer-events-none"
    style="min-width:0;max-width:min(380px, calc(100vw - 32px));width:max-content;right:max(20px, env(safe-area-inset-right));"
></div>