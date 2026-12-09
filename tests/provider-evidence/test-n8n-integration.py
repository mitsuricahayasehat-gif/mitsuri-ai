import json
import uuid
import urllib.request
import urllib.error

URL = (
    "http://127.0.0.1:5678/webhook/"
    "mitsuri-ai/test-provider-evidence"
)

scenarios = [
    ("valid_503", 503, True, None),
    ("retry_after_120", 503, True, 120),
    ("retry_after_901", 503, False, None),
    ("invalid_retry_after", 503, False, None),
    ("wrong_error_code", 503, False, None),
    ("wrong_error_status", 503, False, None),
    ("missing_error_body", 503, False, None),
    ("gateway_502", 502, False, None),
    ("rate_limit_429", 429, False, None),
    ("timeout_504", 504, False, None),
    ("invalid_success", 502, False, None),
    ("success_200", 200, False, None),
]

passed = 0
failed = 0

def check(condition, name):
    global passed, failed

    if condition:
        passed += 1
        print("PASS -", name)
    else:
        failed += 1
        print("FAIL -", name)

for scenario, expected_status, expected_evidence, delay in scenarios:

    print("\n=== SCENARIO:", scenario, "===")

    request_id = str(uuid.uuid4())

    request = urllib.request.Request(
        URL,
        data=json.dumps({
            "request_id": request_id,
            "scenario": scenario
        }).encode(),
        headers={
            "Content-Type": "application/json"
        },
        method="POST"
    )

    try:
        try:
            with urllib.request.urlopen(
                request, timeout=30
            ) as response:
                status = response.status
                raw = response.read()

        except urllib.error.HTTPError as response:
            status = response.code
            raw = response.read()

        print("ACTUAL HTTP:", status)
        print("EXPECTED HTTP:", expected_status)
        print("RESPONSE:", raw.decode(errors="replace"))

        body = json.loads(raw)

        if not isinstance(body, dict):
            raise ValueError("Expected JSON object")

    except Exception as error:
        check(False, f"Request failed: {error}")
        continue

    metadata = body.get("metadata") or {}
    evidence = body.get("provider_evidence")

    check(
        status == expected_status,
        "HTTP status correct"
    )

    check(
        metadata.get("request_id") == request_id,
        "Request ID matches"
    )

    check(
        metadata.get("provider") == "google",
        "Provider correct"
    )

    check(
        metadata.get("workflow_version") == "v3",
        "Workflow version correct"
    )

    check(
        metadata.get("schema_version") == "1.0",
        "Metadata schema correct"
    )

    check(
        metadata.get("model") == "gemini-3.5-flash-lite",
        "Model correct"
    )

    check(
        "MOCK_PRIVATE_PROVIDER_MESSAGE"
        not in raw.decode(),
        "Private provider message not exposed"
    )

    if expected_evidence:

        expected = {
            "schema_version": "1.0",
            "source": "provider_http_response",
            "http_status": 503,
            "provider_error_code": 503,
            "provider_error_status": "UNAVAILABLE",
            "rejection_confirmed": True,
            "temporary_rate_limit": False,
            "retry_after_seconds": delay
        }

        check(
            evidence == expected
            and evidence.get("rejection_confirmed") is True
            and evidence.get("temporary_rate_limit") is False,
            "Complete evidence matches"
        )

        check(
            body.get("error", {}).get("type")
            == "service_unavailable",
            "Error classification correct"
        )

        check(
            "data" not in body,
            "No contradictory success data"
        )

    elif expected_status == 200:

        check(
            "provider_evidence" not in body,
            "Success contains no retry evidence"
        )

        check(
            body.get("data", {}).get("headline")
            == "Mitsuri Mock",
            "Success data preserved"
        )

        check(
            "error" not in body,
            "No error in success response"
        )

        check(
            metadata.get("input_tokens") == 100,
            "Input tokens preserved"
        )

        check(
            metadata.get("output_tokens") == 50,
            "Output tokens preserved"
        )

        check(
            metadata.get("total_tokens") == 150,
            "Total tokens preserved"
        )

        check(
            metadata.get("finish_reason") == "STOP",
            "Finish reason preserved"
        )

    else:

        check(
            "provider_evidence" not in body,
            "Retry evidence correctly denied"
        )

        check(
            isinstance(body.get("error"), dict),
            "Error response preserved"
        )

        check(
            "data" not in body,
            "No contradictory success data"
        )

print("\n=== TEST SUMMARY ===")
print(f"PASSED: {passed}/{passed + failed}")
print(f"FAILED: {failed}")
print(f"SCENARIOS: {len(scenarios)}")

raise SystemExit(0 if failed == 0 else 1)
