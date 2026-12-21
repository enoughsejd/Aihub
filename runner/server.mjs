import http from 'node:http';
import path from 'node:path';
import fs from 'node:fs';
import { randomUUID } from 'node:crypto';
import { spawn } from 'node:child_process';

// Read a simple local .env file without adding a runtime dependency.
const envFile = path.resolve(process.cwd(), '.env');
if (fs.existsSync(envFile)) {
    for (const line of fs.readFileSync(envFile, 'utf8').split(/\\r?\\n/)) {
        const match = line.match(/^\\s*([A-Za-z_][A-Za-z0-9_]*)\\s*=\\s*(.*?)\\s*$/);
        if (!match || Object.prototype.hasOwnProperty.call(process.env, match[1])) continue;
        let value = match[2];
        if ((value.startsWith('"') && value.endsWith('"')) || (value.startsWith("'") && value.endsWith("'"))) value = value.slice(1, -1);
        process.env[match[1]] = value;
    }
}

const MAX_BODY = 24 * 1024;
const MAX_IMAGE_BYTES = 25 * 1024 * 1024;
const PNG_SIGNATURE = Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]);

export function parseModelRegistry(raw) {
    const models = JSON.parse(raw || '[]');
    if (!Array.isArray(models) || models.length === 0) {
        throw new Error('SD_CPP_MODELS must be a non-empty JSON array.');
    }
    const ids = new Set();
    return models.map((model) => {
        if (!model || typeof model.id !== 'string' || !/^[a-z0-9][a-z0-9._-]{1,63}$/.test(model.id)) {
            throw new Error('Each model needs a safe, unique id.');
        }
        if (ids.has(model.id)) throw new Error('Duplicate model id: ' + model.id);
        ids.add(model.id);
        if (typeof model.file !== 'string' || path.basename(model.file) !== model.file || !/\.(gguf|safetensors|ckpt)$/i.test(model.file)) {
            throw new Error('Model file must be a model filename without a directory path.');
        }
        if (!['sd', 'diffusion'].includes(model.flag || 'sd')) {
            throw new Error('Model flag must be sd or diffusion.');
        }
        return {
            id: model.id,
            name: typeof model.name === 'string' ? model.name.slice(0, 80) : model.id,
            file: model.file,
            flag: model.flag || 'sd',
            steps: Number.isInteger(model.steps) ? Math.max(1, Math.min(100, model.steps)) : 25,
            cfgScale: Number.isFinite(model.cfgScale) ? Math.max(0, Math.min(30, model.cfgScale)) : 7,
            sampler: typeof model.sampler === 'string' && /^[a-z0-9_-]{1,32}$/i.test(model.sampler) ? model.sampler : 'euler_a',
        };
    });
}

export function validateGenerationInput(input, models) {
    if (!input || typeof input !== 'object' || Array.isArray(input)) throw new Error('A JSON object is required.');
    const model = models.find((item) => item.id === input.model);
    if (!model) throw new Error('Unknown or unavailable local model.');
    if (typeof input.prompt !== 'string' || !input.prompt.trim() || input.prompt.length > 8000) {
        throw new Error('Prompt must contain 1–8000 characters.');
    }
    const integer = (value, fallback, min, max, label) => {
        const result = value === undefined ? fallback : Number(value);
        if (!Number.isInteger(result) || result < min || result > max) throw new Error(label + ' is out of range.');
        return result;
    };
    const numeric = (value, fallback, min, max, label) => {
        const result = value === undefined ? fallback : Number(value);
        if (!Number.isFinite(result) || result < min || result > max) throw new Error(label + ' is out of range.');
        return result;
    };
    return {
        model,
        prompt: input.prompt.trim(),
        negativePrompt: typeof input.negative_prompt === 'string' ? input.negative_prompt.slice(0, 3000) : '',
        width: integer(input.width, 1024, 256, 1536, 'Width'),
        height: integer(input.height, 1024, 256, 1536, 'Height'),
        steps: integer(input.steps, model.steps, 1, 100, 'Steps'),
        cfgScale: numeric(input.cfg_scale, model.cfgScale, 0, 30, 'CFG scale'),
        seed: integer(input.seed, -1, -1, 2147483647, 'Seed'),
    };
}

function sendJson(res, status, payload) {
    res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store' });
    res.end(JSON.stringify(payload));
}

async function readJson(req) {
    let body = '';
    for await (const chunk of req) {
        body += chunk;
        if (Buffer.byteLength(body) > MAX_BODY) throw new Error('Request body is too large.');
    }
    return JSON.parse(body || '{}');
}

export function createRunnerServer(config = {}) {
    const host = config.host || process.env.SD_CPP_HOST || '127.0.0.1';
    const port = Number(config.port ?? process.env.SD_CPP_PORT ?? 8787);
    const token = config.token ?? process.env.SD_CPP_TOKEN ?? '';
    const binary = path.resolve(config.binary || process.env.SD_CPP_BIN || '');
    const modelsDir = path.resolve(config.modelsDir || process.env.SD_CPP_MODELS_DIR || './models');
    const outputDir = path.resolve(config.outputDir || process.env.SD_CPP_OUTPUT_DIR || './outputs');
    const timeoutMs = Math.max(60_000, Math.min(30 * 60_000, Number(config.timeoutMs || process.env.SD_CPP_TIMEOUT_MS || 600_000)));
    const allowedOrigins = new Set((config.allowedOrigins || process.env.SD_CPP_ALLOWED_ORIGINS || '').split(',').map((s) => s.trim()).filter(Boolean));
    const models = parseModelRegistry(config.modelsJson ?? process.env.SD_CPP_MODELS ?? '[]');
    const jobs = new Map();
    let activeJob = null;

    if (!binary || binary === path.resolve('.')) throw new Error('Set SD_CPP_BIN to the stable-diffusion.cpp sd-cli executable.');
    if (!token && !['127.0.0.1', '::1', 'localhost'].includes(host)) {
        throw new Error('A bearer token is mandatory when the runner binds to a non-loopback interface.');
    }

    fs.mkdirSync(outputDir, { recursive: true });

    const server = http.createServer(async (req, res) => {
        const origin = req.headers.origin;
        if (origin && allowedOrigins.has(origin)) {
            res.setHeader('Access-Control-Allow-Origin', origin);
            res.setHeader('Vary', 'Origin');
            res.setHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type');
            res.setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
        } else if (origin) {
            return sendJson(res, 403, { error: 'Origin is not allowed.' });
        }
        if (req.method === 'OPTIONS') { res.writeHead(204); return res.end(); }

        if (token) {
            const supplied = (req.headers.authorization || '').replace(/^Bearer\s+/i, '');
            if (supplied !== token) return sendJson(res, 401, { error: 'Unauthorized.' });
        }

        const url = new URL(req.url || '/', 'http://localhost');
        if (req.method === 'GET' && url.pathname === '/health') {
            return sendJson(res, 200, { status: 'ok', engine: 'stable-diffusion.cpp', busy: Boolean(activeJob) });
        }
        if (req.method === 'GET' && url.pathname === '/v1/models') {
            return sendJson(res, 200, { models: models.map(({ id, name, file, steps, cfgScale }) => ({
                id, name, installed: fs.existsSync(path.join(modelsDir, file)), steps, cfg_scale: cfgScale,
            })) });
        }
        if (req.method === 'POST' && url.pathname === '/v1/jobs') {
            let input;
            try { input = validateGenerationInput(await readJson(req), models); }
            catch (error) { return sendJson(res, 400, { error: error.message }); }
            if (activeJob) return sendJson(res, 409, { error: 'The local image engine is busy. Try again when the current job finishes.' });
            const modelPath = path.join(modelsDir, input.model.file);
            if (!fs.existsSync(modelPath)) return sendJson(res, 409, { error: 'The selected model file is not installed on the local runner.' });
            const id = randomUUID();
            const outputPath = path.join(outputDir, id + '.png');
            const modelFlag = input.model.flag === 'diffusion' ? '--diffusion-model' : '-m';
            const args = [
                modelFlag, modelPath, '-p', input.prompt, '-o', outputPath,
                '--steps', String(input.steps), '-H', String(input.height), '-W', String(input.width),
                '--cfg-scale', String(input.cfgScale), '--seed', String(input.seed),
                '--sampling-method', input.model.sampler, '-v',
            ];
            if (input.negativePrompt) args.push('-n', input.negativePrompt);
            const job = { id, status: 'running', created_at: new Date().toISOString(), outputPath, error: null, process: null };
            jobs.set(id, job);
            activeJob = id;
            try {
                const child = spawn(binary, args, { cwd: path.dirname(binary), shell: false, windowsHide: true, stdio: ['ignore', 'ignore', 'pipe'] });
                job.process = child;
                let stderr = '';
                child.stderr.on('data', (chunk) => { stderr = (stderr + chunk.toString()).slice(-4000); });
                const timeout = setTimeout(() => child.kill('SIGTERM'), timeoutMs);
                child.once('error', (error) => {
                    clearTimeout(timeout);
                    job.status = 'failed';
                    job.error = error.message;
                    job.process = null;
                    activeJob = null;
                });
                child.once('close', (code) => {
                    clearTimeout(timeout);
                    job.process = null;
                    if (code === 0 && fs.existsSync(outputPath)) {
                        const stat = fs.statSync(outputPath);
                        const header = stat.size <= MAX_IMAGE_BYTES ? fs.readFileSync(outputPath).subarray(0, 8) : Buffer.alloc(0);
                        if (stat.size > 0 && stat.size <= MAX_IMAGE_BYTES && header.equals(PNG_SIGNATURE)) {
                            job.status = 'completed';
                        } else {
                            job.status = 'failed';
                            job.error = 'The engine output was not a valid PNG image within the 25 MB limit.';
                        }
                    } else {
                        job.status = 'failed';
                        job.error = code === 0 ? 'The engine did not create an output image.' : ('sd-cli exited with code ' + code + (stderr ? ': ' + stderr : ''));
                    }
                    activeJob = null;
                });
            } catch (error) {
                job.status = 'failed';
                job.error = error.message;
                activeJob = null;
            }
            return sendJson(res, 202, { id, status: job.status });
        }
        const jobMatch = url.pathname.match(/^\/v1\/jobs\/([a-f0-9-]{36})(?:\/image)?$/i);
        if (req.method === 'GET' && jobMatch) {
            const job = jobs.get(jobMatch[1]);
            if (!job) return sendJson(res, 404, { error: 'Job not found.' });
            if (url.pathname.endsWith('/image')) {
                if (job.status !== 'completed') return sendJson(res, 409, { error: 'Image is not ready.' });
                const image = fs.readFileSync(job.outputPath);
                res.writeHead(200, { 'Content-Type': 'image/png', 'Content-Length': image.length, 'Cache-Control': 'no-store' });
                return res.end(image);
            }
            return sendJson(res, 200, { id: job.id, status: job.status, created_at: job.created_at, error: job.error });
        }
        return sendJson(res, 404, { error: 'Not found.' });
    });

    return { server, listen: () => server.listen(port, host), jobs };
}

if (import.meta.url === `file://${process.argv[1]}`) {
    const { server, listen } = createRunnerServer();
    server.on('error', (error) => { console.error(error.message); process.exitCode = 1; });
    listen();
    console.log('My AI Hub local sd.cpp runner listening on ' + (process.env.SD_CPP_HOST || '127.0.0.1') + ':' + (process.env.SD_CPP_PORT || 8787));
}
