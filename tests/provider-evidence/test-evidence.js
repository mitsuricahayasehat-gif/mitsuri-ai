const fs = require('node:fs');
const assert = require('node:assert/strict');

const original = new Function(
  '$input',
  '$',
  fs.readFileSync(process.argv[2], 'utf8')
);

const candidate = new Function(
  '$input',
  '$',
  fs.readFileSync(process.argv[3], 'utf8')
);

const request = {
  request_id: '12345678-1234-4234-8234-123456789abc'
};

let passed = 0;
let failed = 0;

function execute(fn, response, req = request) {
  return fn(
    {
      first: () => ({ json: response })
    },
    name => {
      assert.equal(name, 'Webhook');

      return {
        first: () => ({
          json: { body: req }
        })
      };
    }
  )[0].json;
}

function check(name, callback) {
  try {
    callback();
    passed++;
    console.log('PASS - ' + name);
  } catch (error) {
    failed++;
    console.log('FAIL - ' + name);
    console.log(error.message);
  }
}

function provider503(headers = {}) {
  return {
    statusCode: 503,
    headers,
    body: {
      error: {
        code: 503,
        status: 'UNAVAILABLE',
        message: 'PRIVATE_PROVIDER_MESSAGE'
      }
    }
  };
}

const accepted = [
  ['No Retry-After', {}, null],
  ['Retry-After zero', {'retry-after': '0'}, 0],
  ['Retry-After 30', {'retry-after': '30'}, 30],
  ['Retry-After 60', {'retry-after': '60'}, 60],
  ['Retry-After 120', {'retry-after': '120'}, 120],
  ['Retry-After 900', {'retry-after': '900'}, 900],
  ['Case-insensitive header', {'Retry-After': '60'}, 60],
  ['Whitespace header', {'retry-after': ' 60 '}, 60]
];

for (const [name, headers, seconds] of accepted) {

  check(name, () => {

    const result = execute(
      candidate,
      provider503(headers)
    );

    assert.equal(result.status_code, 503);

    assert.equal(
      result.response.error.type,
      'service_unavailable'
    );

    assert.equal(
      result.response.metadata.request_id,
      request.request_id
    );

    assert.deepEqual(
      result.response.provider_evidence,
      {
        schema_version: '1.0',
        source: 'provider_http_response',
        http_status: 503,
        provider_error_code: 503,
        provider_error_status: 'UNAVAILABLE',
        rejection_confirmed: true,
        temporary_rate_limit: false,
        retry_after_seconds: seconds
      }
    );

    assert.ok(
      !JSON.stringify(result)
        .includes('PRIVATE_PROVIDER_MESSAGE')
    );
  });
}

const rejectedHeaders = [
  ['Exceeds maximum', '901'],
  ['Negative delay', '-1'],
  ['Decimal delay', '1.5'],
  ['Non-numeric delay', 'abc'],
  ['Empty delay', ''],
  ['Multiple values', '30, 60'],
  ['Array header', ['30', '60']],
  ['Numeric header type', 30],
  ['Null header value', null],
  ['HTTP date not yet supported',
    'Wed, 02 Dec 2026 10:00:00 GMT'],
  ['Excessive integer', '999999999999999999999'],
  ['Scientific notation', '1e2']
];

for (const [name, value] of rejectedHeaders) {

  check(name, () => {

    const result = execute(
      candidate,
      provider503({'retry-after': value})
    );

    assert.equal(result.status_code, 503);

    assert.equal(
      result.response.provider_evidence,
      undefined
    );
  });
}

check('Conflicting header names', () => {
  const result = execute(
    candidate,
    provider503({
      'Retry-After': '30',
      'retry-after': '60'
    })
  );

  assert.equal(
    result.response.provider_evidence,
    undefined
  );
});

const invalidBodies = [
  ['Missing body', null],
  ['Empty body', {}],
  ['HTML response', '<html>503</html>'],
  ['Missing error code',
    {error: {status: 'UNAVAILABLE'}}],
  ['String error code',
    {error: {code: '503', status: 'UNAVAILABLE'}}],
  ['Wrong error code',
    {error: {code: 502, status: 'UNAVAILABLE'}}],
  ['Wrong provider status',
    {error: {code: 503, status: 'INTERNAL'}}],
  ['Missing error message',
    {error: {code: 503, status: 'UNAVAILABLE'}}],
  ['Empty error message',
    {error: {
      code: 503,
      status: 'UNAVAILABLE',
      message: ''
    }}],
  ['Contradictory candidates',
    {...provider503().body, candidates: []}],
  ['Contradictory usage',
    {...provider503().body, usageMetadata: {}}],
  ['Contradictory data',
    {...provider503().body, data: {}}]
];

for (const [name, body] of invalidBodies) {

  check(name, () => {

    const result = execute(
      candidate,
      {...provider503(), body}
    );

    assert.equal(
      result.response.provider_evidence,
      undefined
    );
  });
}

for (const status of [
  400, 401, 403, 408, 429, 500, 502, 504
]) {

  check('HTTP ' + status + ' denied evidence', () => {

    const response = {
      ...provider503(),
      statusCode: status
    };

    const result = execute(candidate, response);

    assert.equal(result.status_code, status);

    assert.equal(
      result.response.provider_evidence,
      undefined
    );

    assert.deepEqual(
      result.response.error,
      execute(original, response).response.error
    );
  });
}

for (const req of [
  {},
  {request_id: 'invalid'},
  {request_id: 123}
]) {

  check('Invalid request identity', () => {

    const result = execute(
      candidate,
      provider503(),
      req
    );

    assert.equal(
      result.response.provider_evidence,
      undefined
    );
  });
}

const success = {
  statusCode: 200,
  headers: {},
  body: {
    candidates: [{
      finishReason: 'STOP',
      content: {
        parts: [{
          text: JSON.stringify({
            headline: 'Mitsuri Mock',
            caption: 'Offline test'
          })
        }]
      }
    }],
    modelVersion: 'gemini-3.5-flash-lite',
    usageMetadata: {
      promptTokenCount: 100,
      candidatesTokenCount: 50,
      totalTokenCount: 165,
      thoughtsTokenCount: 15,
      cachedContentTokenCount: 20
    }
  }
};

check('Success response fully backward compatible', () => {

  assert.deepEqual(
    execute(candidate, success),
    execute(original, success)
  );
});

check('Invalid success response never gains evidence', () => {

  const response = {
    statusCode: 200,
    headers: {},
    body: {}
  };

  const result = execute(candidate, response);

  assert.equal(result.status_code, 502);

  assert.equal(
    result.response.provider_evidence,
    undefined
  );

  assert.deepEqual(
    result.response.error,
    execute(original, response).response.error
  );
});

console.log('\n=== TEST SUMMARY ===');
console.log(`PASSED: ${passed}/${passed + failed}`);
console.log(`FAILED: ${failed}`);
console.log('REAL API REQUESTS: 0');
console.log('PRODUCTION WORKFLOW CHANGES: 0');

process.exitCode = failed === 0 ? 0 : 1;
