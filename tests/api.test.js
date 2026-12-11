const test = require("node:test");
const assert = require("node:assert/strict");
const { ApiError, Client } = require("../js/api.js");

function jsonResponse(status, payload) {
    return {
        ok: status >= 200 && status < 300,
        status,
        json: async () => payload
    };
}

test("mutating API calls acquire and send a CSRF token with same-origin credentials", async () => {
    const calls = [];
    const client = new Client({
        endpoint: "/api/index.php",
        fetchImpl: async (url, options) => {
            calls.push({ url, options });
            if (new URL(url, "http://localhost").searchParams.get("path") === "/csrf") {
                return jsonResponse(200, { ok: true, data: { csrfToken: "a".repeat(64) } });
            }
            return jsonResponse(200, { ok: true, data: { user: { email: "student@example.edu" } } });
        }
    });

    await client.login({ email: "student@example.edu", password: "example-password" });
    assert.equal(calls.length, 2);
    assert.match(calls[0].url, /path=%2Fcsrf/);
    assert.match(calls[1].url, /path=%2Fauth%2Flogin/);
    assert.equal(calls[1].options.method, "POST");
    assert.equal(calls[1].options.credentials, "same-origin");
    assert.equal(calls[1].options.cache, "no-store");
    assert.equal(calls[1].options.headers["X-CSRF-Token"], "a".repeat(64));
    assert.deepEqual(JSON.parse(calls[1].options.body), {
        email: "student@example.edu",
        password: "example-password"
    });
});

test("game completion sends only the opaque session identifier", async () => {
    const calls = [];
    const client = new Client({
        fetchImpl: async (url, options) => {
            calls.push({ url, options });
            return jsonResponse(200, { ok: true, data: { result: {} } });
        }
    });
    client.csrfToken = "test-token";

    await client.completeGame({ sessionId: "9b9e27dd-198a-4fdc-a750-f3b4a910db62" });
    assert.deepEqual(JSON.parse(calls[0].options.body), {
        sessionId: "9b9e27dd-198a-4fdc-a750-f3b4a910db62"
    });
    assert.match(calls[0].url, /path=%2Fgames%2Fcomplete/);
});

test("API error responses preserve safe status and machine-readable code", async () => {
    const client = new Client({
        fetchImpl: async () => jsonResponse(503, {
            ok: false,
            error: { code: "database_unavailable", message: "Database unavailable." }
        })
    });

    await assert.rejects(client.initializeSession(), (error) => {
        assert.ok(error instanceof ApiError);
        assert.equal(error.status, 503);
        assert.equal(error.code, "database_unavailable");
        assert.equal(error.message, "Database unavailable.");
        return true;
    });
});

test("session initialization updates the client authentication state", async () => {
    const client = new Client({
        fetchImpl: async () => jsonResponse(200, {
            ok: true,
            data: { authenticated: true, user: { email: "student@example.edu" } }
        })
    });

    const data = await client.initializeSession();
    assert.equal(data.authenticated, true);
    assert.equal(client.authenticated, true);
});
