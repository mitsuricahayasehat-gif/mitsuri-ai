const httpResponse = $input.first().json;
const request = $('Webhook').first().json.body;

const statusCode = httpResponse.statusCode;
const response = httpResponse.body;

function errorResponse(
  status,
  type,
  message,
  evidence = null
) {
  return [{
    json: {
      status_code: status,
      response: {
        error: {
          type: type,
          message: message
        },
        metadata: {
          schema_version: '1.0',
          request_id: request.request_id,
          provider: 'google',
          workflow_version: 'v3',
          model: 'gemini-3.5-flash-lite'
        },
        ...(evidence !== null
          ? { provider_evidence: evidence }
          : {})
      }
    }
  }];
}


// Provider evidence extraction.
// Evidence is a retry candidate, not proof of non-execution.

function isRecord(value) {
  return value !== null
    && typeof value === 'object'
    && !Array.isArray(value);
}

function parseRetryAfter(headers) {

  if (headers === undefined || headers === null) {
    return { valid: true, seconds: null };
  }

  if (!isRecord(headers)) {
    return { valid: false, seconds: null };
  }

  const matches = Object.entries(headers)
    .filter(([key]) =>
      key.toLowerCase() === 'retry-after'
    );

  if (matches.length === 0) {
    return { valid: true, seconds: null };
  }

  if (matches.length !== 1) {
    return { valid: false, seconds: null };
  }

  const value = matches[0][1];

  // Initial implementation accepts delta-seconds only.
  if (
    typeof value !== 'string'
    || !/^[0-9]{1,10}$/.test(value.trim())
  ) {
    return { valid: false, seconds: null };
  }

  const seconds = Number(value.trim());

  if (
    !Number.isSafeInteger(seconds)
    || seconds < 0
    || seconds > 900
  ) {
    return { valid: false, seconds: null };
  }

  return { valid: true, seconds };
}

function extractProviderEvidence(
  status,
  body,
  headers
) {

  // Conservative initial allowlist.
  if (status !== 503) {
    return null;
  }

  if (
    typeof request?.request_id !== 'string'
    || !/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i
      .test(request.request_id)
  ) {
    return null;
  }

  if (
    !isRecord(body)
    || !isRecord(body.error)
    || body.error.code !== 503
    || body.error.status !== 'UNAVAILABLE'
    || typeof body.error.message !== 'string'
    || body.error.message.trim() === ''
  ) {
    return null;
  }

  // Reject contradictory success information.
  if (
    Object.hasOwn(body, 'candidates')
    || Object.hasOwn(body, 'usageMetadata')
    || Object.hasOwn(body, 'data')
  ) {
    return null;
  }

  const retryAfter = parseRetryAfter(headers);

  if (!retryAfter.valid) {
    return null;
  }

  return {
    schema_version: '1.0',
    source: 'provider_http_response',
    http_status: 503,
    provider_error_code: 503,
    provider_error_status: 'UNAVAILABLE',
    rejection_confirmed: true,
    temporary_rate_limit: false,
    retry_after_seconds: retryAfter.seconds
  };
}

// Validate HTTP response structure
if (!Number.isInteger(statusCode)) {
  return errorResponse(
    502,
    'invalid_response',
    'Invalid provider HTTP response.'
  );
}

// Handle provider HTTP errors
if (statusCode < 200 || statusCode >= 300) {
  const errors = {
    400: ['bad_request', 'Invalid AI request.'],
    401: ['authentication_error', 'AI authentication failed.'],
    403: ['authentication_error', 'AI access denied.'],
    408: ['timeout', 'AI request timed out.'],
    429: ['rate_limit', 'AI rate limit reached.'],
    500: ['http_error', 'AI provider internal error.'],
    502: ['http_error', 'AI provider gateway error.'],
    503: ['service_unavailable', 'AI provider temporarily unavailable.'],
    504: ['timeout', 'AI provider gateway timeout.']
  };

  const [type, message] = errors[statusCode] ??
    ['http_error', 'AI provider returned an error.'];

  const safeStatus =
    statusCode >= 400 && statusCode <= 599
      ? statusCode
      : 502;

  const evidence = extractProviderEvidence(
    statusCode,
    response,
    httpResponse.headers
  );

  return errorResponse(
    safeStatus,
    type,
    message,
    evidence
  );
}

// Validate Gemini response
const candidate = response?.candidates?.[0];

if (!candidate) {
  return errorResponse(
    502,
    'invalid_response',
    'Gemini returned no candidate.'
  );
}

if (candidate.finishReason !== 'STOP') {
  return errorResponse(
    502,
    'invalid_response',
    'Gemini generation did not complete normally.'
  );
}

const rawText = candidate.content?.parts
  ?.filter(part =>
    !part.thought &&
    typeof part.text === 'string'
  )
  .map(part => part.text)
  .join('');

if (!rawText) {
  return errorResponse(
    502,
    'invalid_response',
    'Gemini returned empty content.'
  );
}

const cleanedText = rawText
  .replace(/^```(?:json)?\s*/i, '')
  .replace(/\s*```$/, '')
  .trim();

let content;

try {
  content = JSON.parse(cleanedText);
} catch (error) {
  return errorResponse(
    502,
    'invalid_response',
    'Gemini returned invalid JSON.'
  );
}

if (
  !content ||
  typeof content !== 'object' ||
  Array.isArray(content)
) {
  return errorResponse(
    502,
    'invalid_response',
    'Invalid Gemini content structure.'
  );
}

const usage = response.usageMetadata ?? {};

// Successful response
return [{
  json: {
    status_code: 200,
    response: {
      data: content,
      metadata: {
        schema_version: '1.0',
        request_id: request.request_id,
        provider: 'google',
        model: response.modelVersion ??
          'gemini-3.5-flash-lite',
        model_source: response.modelVersion
          ? 'provider'
          : 'configured',
        workflow_version: 'v3',
        input_tokens:
          usage.promptTokenCount ?? null,
        output_tokens:
          usage.candidatesTokenCount ?? null,
        total_tokens:
          usage.totalTokenCount ?? null,
        thinking_tokens:
          usage.thoughtsTokenCount ?? null,
        cached_tokens:
          usage.cachedContentTokenCount ?? null,
        finish_reason: candidate.finishReason,
        estimated_cost: null,
        currency: 'IDR'
      }
    }
  }
}];