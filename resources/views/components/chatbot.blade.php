<div id="store-chatbot" class="fixed bottom-5 right-5 z-50 font-sans">
    {{-- Chat Window --}}
    <div id="chatbot-window"
         class="hidden mb-3 flex h-[500px] w-[350px] max-w-[calc(100vw-2.5rem)] flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-2xl">

        {{-- Header --}}
        <div class="flex items-center justify-between bg-indigo-600 px-4 py-3 text-white">
            <div>
                <h3 class="text-sm font-semibold leading-tight">{{ config('app.name', 'Store') }} Assistant</h3>
                <p class="text-[11px] text-indigo-100">Products, stock & order tracking</p>
            </div>
            <div class="flex items-center gap-2">
                <button type="button"
                        id="chatbot-clear"
                        title="Clear chat"
                        class="rounded-md px-2 py-1 text-xs text-indigo-100 transition hover:bg-indigo-500 hover:text-white">
                    Clear
                </button>
                <button type="button"
                        id="chatbot-close"
                        aria-label="Close chat"
                        class="rounded-md p-1 text-indigo-100 transition hover:bg-indigo-500 hover:text-white">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        {{-- Messages Container --}}
        <div id="chatbot-messages" class="flex-1 space-y-3 overflow-y-auto bg-gray-50 p-4 text-sm">
            {{-- Default greeting (hidden if history exists) --}}
            <div id="chatbot-welcome" class="space-y-3">
                <div class="max-w-[85%] rounded-2xl rounded-tl-sm bg-white px-3.5 py-2.5 text-gray-800 shadow-sm ring-1 ring-gray-100">
                    Hi! I can help you check product prices, stock availability, or track your recent orders.
                </div>

                {{-- Quick Prompt Chips --}}
                <div class="flex flex-wrap gap-1.5">
                    <button type="button"
                            data-prompt="Track my latest order"
                            class="chatbot-chip rounded-full border border-indigo-200 bg-white px-3 py-1 text-xs font-medium text-indigo-700 transition hover:bg-indigo-50">
                        Track my latest order
                    </button>
                    <button type="button"
                            data-prompt="Show me products currently on sale"
                            class="chatbot-chip rounded-full border border-indigo-200 bg-white px-3 py-1 text-xs font-medium text-indigo-700 transition hover:bg-indigo-50">
                        Products on sale
                    </button>
                    <button type="button"
                            data-prompt="What are your latest arrivals?"
                            class="chatbot-chip rounded-full border border-indigo-200 bg-white px-3 py-1 text-xs font-medium text-indigo-700 transition hover:bg-indigo-50">
                        Latest arrivals
                    </button>
                </div>
            </div>
        </div>

        {{-- Typing Indicator --}}
        <div id="chatbot-typing" class="hidden border-t border-gray-100 bg-gray-50 px-4 py-1.5 text-xs text-gray-500">
            Assistant is thinking...
        </div>

        {{-- Input Form --}}
        <form id="chatbot-form" class="flex items-center gap-2 border-t border-gray-200 bg-white p-3">
            <input type="text"
                   id="chatbot-input"
                   maxlength="1000"
                   autocomplete="off"
                   placeholder="Ask about products or orders..."
                   class="flex-1 rounded-xl border border-gray-300 px-3 py-2 text-sm text-gray-800 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20" />
            <button type="submit"
                    id="chatbot-send"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M12 5l7 7-7 7" />
                </svg>
            </button>
        </form>
    </div>

    {{-- Floating Toggle Button --}}
    <button type="button"
            id="chatbot-toggle"
            aria-label="Open store assistant"
            class="ml-auto flex h-14 w-14 items-center justify-center rounded-full bg-indigo-600 text-white shadow-lg transition hover:scale-105 hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-500/30">
        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round"
                  d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
        </svg>
    </button>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const toggleBtn   = document.getElementById('chatbot-toggle');
    const closeBtn    = document.getElementById('chatbot-close');
    const clearBtn    = document.getElementById('chatbot-clear');
    const chatWindow  = document.getElementById('chatbot-window');
    const messagesEl  = document.getElementById('chatbot-messages');
    const welcomeEl   = document.getElementById('chatbot-welcome');
    const typingEl    = document.getElementById('chatbot-typing');
    const formEl      = document.getElementById('chatbot-form');
    const inputEl     = document.getElementById('chatbot-input');
    const sendBtn     = document.getElementById('chatbot-send');

    const csrfToken   = @json(csrf_token());
    const historyUrl  = @json(route('chatbot.history'));
    const messageUrl  = @json(route('chatbot.message'));
    const clearUrl    = @json(route('chatbot.clear'));

    let historyLoaded = false;

    const scrollToBottom = () => {
        messagesEl.scrollTop = messagesEl.scrollHeight;
    };

    // Safe minimal formatter: escapes HTML first, then converts **bold** and [label](url)
    const formatText = (raw) => {
        const escaped = raw
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');

        return escaped
            .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
            .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" class="underline text-indigo-600 hover:text-indigo-800">$1</a>')
            .replace(/\n/g, '<br>');
    };

    const appendMessage = (role, content, isError = false) => {
        if (welcomeEl) welcomeEl.classList.add('hidden');

        const wrapper = document.createElement('div');
        wrapper.className = role === 'user' ? 'flex justify-end' : 'flex justify-start';

        const bubble = document.createElement('div');
        if (role === 'user') {
            bubble.className = 'max-w-[85%] rounded-2xl rounded-tr-sm bg-indigo-600 px-3.5 py-2.5 text-white shadow-sm';
            bubble.textContent = content;
        } else if (isError) {
            bubble.className = 'max-w-[85%] rounded-2xl rounded-tl-sm bg-red-50 px-3.5 py-2.5 text-red-700 ring-1 ring-red-200';
            bubble.textContent = content;
        } else {
            bubble.className = 'max-w-[85%] rounded-2xl rounded-tl-sm bg-white px-3.5 py-2.5 text-gray-800 shadow-sm ring-1 ring-gray-100';
            bubble.innerHTML = formatText(content);
        }

        wrapper.appendChild(bubble);
        messagesEl.appendChild(wrapper);
        scrollToBottom();
    };

    const loadHistory = async () => {
        if (historyLoaded) return;
        historyLoaded = true;

        try {
            const res = await fetch(historyUrl, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();

            if (Array.isArray(data.messages) && data.messages.length > 0) {
                data.messages.forEach((m) => appendMessage(m.role, m.content));
            }
        } catch (err) {
            console.error('Failed to load chat history', err);
        }
    };

    const sendMessage = async (text) => {
        const message = text.trim();
        if (!message) return;

        appendMessage('user', message);
        inputEl.value = '';
        inputEl.disabled = true;
        sendBtn.disabled = true;
        typingEl.classList.remove('hidden');

        try {
            const res = await fetch(messageUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ message }),
            });

            const data = await res.json();

            if (!res.ok || data.error) {
                appendMessage('assistant', data.error || 'Something went wrong. Please try again.', true);
            } else {
                appendMessage('assistant', data.reply);
            }
        } catch (err) {
            appendMessage('assistant', 'Network error. Please check your connection and try again.', true);
        } finally {
            typingEl.classList.add('hidden');
            inputEl.disabled = false;
            sendBtn.disabled = false;
            inputEl.focus();
        }
    };

    toggleBtn.addEventListener('click', () => {
        chatWindow.classList.toggle('hidden');
        if (!chatWindow.classList.contains('hidden')) {
            loadHistory();
            inputEl.focus();
        }
    });

    closeBtn.addEventListener('click', () => chatWindow.classList.add('hidden'));

    clearBtn.addEventListener('click', async () => {
        try {
            await fetch(clearUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            messagesEl.querySelectorAll(':scope > div:not(#chatbot-welcome)').forEach((el) => el.remove());
            if (welcomeEl) welcomeEl.classList.remove('hidden');
        } catch (err) {
            console.error('Failed to clear chat', err);
        }
    });

    formEl.addEventListener('submit', (e) => {
        e.preventDefault();
        sendMessage(inputEl.value);
    });

    document.querySelectorAll('.chatbot-chip').forEach((chip) => {
        chip.addEventListener('click', () => sendMessage(chip.dataset.prompt || ''));
    });
});
</script>
