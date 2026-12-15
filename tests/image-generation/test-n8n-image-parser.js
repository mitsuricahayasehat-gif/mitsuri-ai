#!/usr/bin/env node
'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const workflowPath = path.resolve(
  __dirname,
  '../../n8n/workflows/mitsuri-ai-image-generation-v1.json'
);
const workflow = JSON.parse(fs.readFileSync(workflowPath, 'utf8'));

const validateNode = workflow.nodes.find((n) => n.name === 'Validate Request');
const parseNode = workflow.nodes.find((n) => n.name === 'Parse & Validate Image Response');

assert.ok(validateNode, 'Validate Request node must exist');
assert.ok(parseNode, 'Parse & Validate Image Response node must exist');

function runCodeNode(jsCode, inputJson, namedInputs = {}) {
  const fn = new Function('$input', '$', jsCode);
  const $input = {
    first: () => ({ json: inputJson }),
  };
  const $ = (name) => ({
    first: () => ({ json: namedInputs[name] }),
  });
  return fn($input, $);
}

const VALID_UUID = '550e8400-e29b-41d4-a716-446655440000';

// 1. Validate Request accepts valid payload
{
  const out = runCodeNode(validateNode.parameters.jsCode, {
    body: {
      request_id: VALID_UUID,
      provider: 'google',
      model: 'gemini-2.5-flash-image',
      aspect_ratio: '4:5',
      prompt: 'Luxury Japanese family massage spa room',
    },
  });
  assert.equal(out[0].json.valid, true);
  assert.equal(out[0].json.model, 'gemini-2.5-flash-image');
  assert.equal(out[0].json.aspect_ratio, '4:5');
  assert.deepEqual(
    out[0].json.gemini_payload.generationConfig.imageConfig,
    { aspectRatio: '4:5' }
  );
}

// 2. Validate Request rejects invalid UUID or unsupported provider
{
  const outBadUuid = runCodeNode(validateNode.parameters.jsCode, {
    body: { request_id: 'not-a-uuid', prompt: 'hello' },
  });
  assert.equal(outBadUuid[0].json.valid, false);
  assert.equal(outBadUuid[0].json.status_code, 400);

  const outBadProvider = runCodeNode(validateNode.parameters.jsCode, {
    body: { request_id: VALID_UUID, provider: 'openai', prompt: 'hello' },
  });
  assert.equal(outBadProvider[0].json.valid, false);
  assert.equal(outBadProvider[0].json.status_code, 400);
}

// 3. Parse Node extracts inlineData base64 image + metadata cleanly
{
  const reqCtx = {
    request_id: VALID_UUID,
    model: 'gemini-2.5-flash-image',
    aspect_ratio: '4:5',
  };
  const out = runCodeNode(
    parseNode.parameters.jsCode,
    {
      statusCode: 200,
      headers: {},
      body: {
        modelVersion: 'gemini-2.5-flash-image',
        candidates: [
          {
            finishReason: 'STOP',
            content: {
              parts: [
                { text: 'Warm Japanese spa composition.' },
                {
                  inlineData: {
                    mimeType: 'image/png',
                    data: 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
                  },
                },
              ],
            },
          },
        ],
        usageMetadata: {
          promptTokenCount: 120,
          candidatesTokenCount: 1290,
          totalTokenCount: 1410,
        },
      },
    },
    { 'Validate Request': reqCtx }
  );

  assert.equal(out[0].json.status_code, 200);
  assert.equal(out[0].json.response.data.mime_type, 'image/png');
  assert.ok(out[0].json.response.data.image_base64.length > 20);
  assert.equal(out[0].json.response.data.revised_note, 'Warm Japanese spa composition.');
  assert.equal(out[0].json.response.metadata.provider, 'google');
  assert.equal(out[0].json.response.metadata.workflow_version, 'image-v1');
  assert.equal(out[0].json.response.metadata.model_source, 'provider');
  assert.equal(out[0].json.response.metadata.total_tokens, 1410);
}

// 4. Parse Node rejects 200 response missing image payload
{
  const reqCtx = {
    request_id: VALID_UUID,
    model: 'gemini-2.5-flash-image',
    aspect_ratio: '4:5',
  };
  const out = runCodeNode(
    parseNode.parameters.jsCode,
    {
      statusCode: 200,
      headers: {},
      body: {
        candidates: [
          {
            finishReason: 'STOP',
            content: { parts: [{ text: 'Text only, no image.' }] },
          },
        ],
      },
    },
    { 'Validate Request': reqCtx }
  );
  assert.equal(out[0].json.status_code, 502);
  assert.equal(out[0].json.response.error.type, 'invalid_response');
}

// 5. Parse Node sanitizes 503 error and includes provider_evidence
{
  const reqCtx = {
    request_id: VALID_UUID,
    model: 'gemini-2.5-flash-image',
    aspect_ratio: '4:5',
  };
  const out = runCodeNode(
    parseNode.parameters.jsCode,
    {
      statusCode: 503,
      headers: { 'Retry-After': '45' },
      body: {
        error: {
          code: 503,
          status: 'UNAVAILABLE',
          message: 'PRIVATE_RAW_PROVIDER_DETAIL',
        },
      },
    },
    { 'Validate Request': reqCtx }
  );
  assert.equal(out[0].json.status_code, 503);
  assert.equal(out[0].json.response.error.type, 'service_unavailable');
  assert.ok(!JSON.stringify(out).includes('PRIVATE_RAW_PROVIDER_DETAIL'));
  assert.equal(out[0].json.response.provider_evidence.retry_after_seconds, 45);
  assert.equal(out[0].json.response.provider_evidence.rejection_confirmed, true);
}

console.log('ALL 5 N8N IMAGE WORKFLOW PARSER TESTS PASSED');
