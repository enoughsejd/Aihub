(function () {
    'use strict';

    const config = window.MyAIHubImageChat;
    const root = document.getElementById('my-ai-hub-image-chat');
    if (!config || !root) return;

    const form = document.getElementById('my-ai-hub-image-chat-form');
    const promptField = document.getElementById('my-ai-hub-image-chat-prompt');
    const messages = document.getElementById('my-ai-hub-image-chat-messages');
    const status = document.getElementById('my-ai-hub-image-chat-status');
    const send = document.getElementById('my-ai-hub-image-chat-send');
    const newChat = document.getElementById('my-ai-hub-image-chat-new');
    let previousResponseId = null;

    function addMessage(kind, text) {
        const item = document.createElement('article');
        item.className = 'my-ai-hub-chat-message my-ai-hub-chat-' + kind;
        const label = document.createElement('strong');
        label.textContent = kind === 'user' ? 'Du' : 'My AI Hub';
        const body = document.createElement('p');
        body.textContent = text;
        item.append(label, body);
        messages.appendChild(item);
        item.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        return item;
    }

    async function submitPrompt(prompt) {
        const response = await fetch(config.root.replace(/\/$/, '/') + config.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
            body: JSON.stringify({ prompt, previous_response_id: previousResponseId }),
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || 'Bildgenereringen misslyckades (' + response.status + ').');
        return data;
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        const prompt = promptField.value.trim();
        if (!prompt || send.disabled) return;

        addMessage('user', prompt);
        promptField.value = '';
        send.disabled = true;
        status.textContent = 'Skapar bild…';
        const pending = addMessage('assistant', 'Arbetar med din bild. Det kan ta en liten stund…');

        try {
            const data = await submitPrompt(prompt);
            previousResponseId = data.response_id || previousResponseId;
            pending.querySelector('p').textContent = data.text || 'Bilden är klar.';
            if (data.image_url) {
                const image = document.createElement('img');
                image.src = data.image_url;
                image.alt = 'AI-genererad bild';
                image.loading = 'lazy';
                image.className = 'my-ai-hub-chat-generated-image';
                const link = document.createElement('a');
                link.href = data.image_url;
                link.target = '_blank';
                link.rel = 'noopener';
                link.textContent = 'Öppna originalbild';
                pending.append(image, link);
            }
            if (data.attachment_id) {
                const mediaLink = document.createElement('a');
                mediaLink.href = 'upload.php?item=' + encodeURIComponent(data.attachment_id);
                mediaLink.textContent = 'Visa i mediabiblioteket';
                mediaLink.className = 'my-ai-hub-chat-media-link';
                pending.appendChild(mediaLink);
            }
            status.textContent = 'Bilden är klar och sparad i mediabiblioteket.';
        } catch (error) {
            pending.querySelector('p').textContent = error.message || 'Något gick fel.';
            pending.classList.add('my-ai-hub-chat-error');
            status.textContent = 'Genereringen misslyckades.';
        } finally {
            send.disabled = false;
            promptField.focus();
        }
    });

    newChat.addEventListener('click', function () {
        previousResponseId = null;
        messages.replaceChildren();
        const welcome = document.createElement('div');
        welcome.className = 'my-ai-hub-chat-welcome';
        const heading = document.createElement('strong');
        heading.textContent = 'Ny konversation';
        const paragraph = document.createElement('p');
        paragraph.textContent = 'Beskriv bilden du vill skapa.';
        welcome.append(heading, paragraph);
        messages.appendChild(welcome);
        status.textContent = 'Redo för en ny konversation.';
        promptField.focus();
    });
}());
