import test from 'node:test';
import assert from 'node:assert/strict';
import { parseModelRegistry, validateGenerationInput } from './server.mjs';

const models = parseModelRegistry(JSON.stringify([
    { id: 'sd15-realistic', name: 'Realistic SD 1.5', file: 'realistic.safetensors', flag: 'sd', steps: 25 },
    { id: 'z-image-turbo', name: 'Z-Image Turbo', file: 'z-image.gguf', flag: 'diffusion', steps: 8, cfgScale: 1 },
]));

test('accepts valid SD and diffusion model definitions', () => {
    assert.equal(models.length, 2);
    assert.equal(models[1].flag, 'diffusion');
});

test('rejects path traversal in model filenames', () => {
    assert.throws(() => parseModelRegistry('[{"id":"bad-model","file":"../secret.safetensors"}]'));
});

test('validates prompt and generation bounds', () => {
    const result = validateGenerationInput({ model: 'z-image-turbo', prompt: 'A quiet mountain lake' }, models);
    assert.equal(result.width, 1024);
    assert.equal(result.steps, 8);
    assert.equal(result.model.flag, 'diffusion');
    assert.throws(() => validateGenerationInput({ model: 'z-image-turbo', prompt: '' }, models));
    assert.throws(() => validateGenerationInput({ model: 'z-image-turbo', prompt: 'test', width: 9000 }, models));
    assert.throws(() => validateGenerationInput({ model: 'not-installed', prompt: 'test' }, models));
});

test('rejects duplicate model IDs and unsafe ids', () => {
    assert.throws(() => parseModelRegistry('[{"id":"same","file":"a.gguf"},{"id":"same","file":"b.gguf"}]'));
    assert.throws(() => parseModelRegistry('[{"id":"../bad","file":"a.gguf"}]'));
});
