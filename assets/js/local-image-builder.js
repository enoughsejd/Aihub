(function () {
    'use strict';

    const config = window.MyAIHubLocalImageBuilder;
    const root = document.getElementById('my-ai-hub-local-image-builder');
    if (!config || !root) return;

    const byId = (id) => document.getElementById('my-ai-hub-local-' + id);
    const modelSelect = byId('model');
    const generateButton = byId('generate');
    const status = byId('status');
    const result = byId('result');
    const preview = byId('preview');
    const attachment = byId('attachment');

    function setStatus(message, isError) {
        status.textContent = message;
        status.style.color = isError ? '#b32d2e' : '';
    }

    async function api(path, options) {
        const response = await fetch(config.root.replace(/\/$/, '/') + config.namespace + path, {
            credentials: 'same-origin',
            ...options,
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': config.nonce,
                ...(options && options.headers ? options.headers : {}),
            },
        });
        const contentType = response.headers.get('content-type') || '';
        const data = contentType.includes('application/json') ? await response.json() : {};
        if (!response.ok) throw new Error(data.message || data.error || ('HTTP ' + response.status));
        return data;
    }

    async function loadModels() {
        try {
            setStatus(config.strings.loading, false);
            const data = await api('/models', { method: 'GET' });
            const models = (data.models || []).filter((model) => model.installed);
            modelSelect.replaceChildren();
            for (const model of models) {
                const option = document.createElement('option');
                option.value = model.id;
                option.dataset.steps = String(model.steps || 25);
                option.dataset.cfgScale = String(model.cfg_scale ?? 7);
                option.textContent = model.name + ' (' + model.id + ')';
                modelSelect.appendChild(option);
            }
            if (!models.length) {
                const option = document.createElement('option');
                option.value = '';
                option.textContent = config.strings.noModels;
                modelSelect.appendChild(option);
                generateButton.disabled = true;
                setStatus(config.strings.noModels, true);
                return;
            }
            const applyModelDefaults = () => {
                const selected = modelSelect.selectedOptions[0];
                if (!selected) return;
                byId('steps').value = selected.dataset.steps || '25';
                byId('cfg').value = selected.dataset.cfgScale || '7';
            };
            modelSelect.addEventListener('change', applyModelDefaults);
            applyModelDefaults();
            generateButton.disabled = false;
            setStatus('Lokal bildmotor ansluten. ' + models.length + ' modell(er) installerade.', false);
        } catch (error) {
            setStatus(error.message, true);
            generateButton.disabled = true;
        }
    }

    async function waitForJob(jobId) {
        const deadline = Date.now() + 30 * 60 * 1000;
        while (Date.now() < deadline) {
            await new Promise((resolve) => window.setTimeout(resolve, 2000));
            const job = await api('/jobs/' + encodeURIComponent(jobId), { method: 'GET' });
            if (job.status === 'completed') return job;
            if (job.status === 'failed') throw new Error(job.error || config.strings.failed);
            setStatus(config.strings.generating + ' (' + job.status + ')', false);
        }
        throw new Error('Tidsgränsen för bildgenerering överskreds.');
    }

    generateButton.addEventListener('click', async function () {
        const prompt = byId('prompt').value.trim();
        if (!prompt) {
            setStatus('Skriv en prompt först.', true);
            return;
        }
        generateButton.disabled = true;
        result.hidden = true;
        setStatus(config.strings.generating, false);
        try {
            const queued = await api('/jobs', {
                method: 'POST',
                body: JSON.stringify({
                    model: modelSelect.value,
                    prompt,
                    negative_prompt: byId('negative').value,
                    width: Number(byId('width').value),
                    height: Number(byId('height').value),
                    steps: Number(byId('steps').value),
                    cfg_scale: Number(byId('cfg').value),
                    seed: Number(byId('seed').value),
                }),
            });
            const completed = await waitForJob(queued.id);
            if (!completed.image_url || !completed.attachment_id) throw new Error('Bilden sparades inte i mediabiblioteket.');
            preview.src = completed.image_url;
            attachment.href = completed.image_url;
            result.hidden = false;
            setStatus(config.strings.ready, false);
        } catch (error) {
            setStatus(error.message || config.strings.failed, true);
        } finally {
            generateButton.disabled = false;
        }
    });

    loadModels();
}());
