(function (root, factory) {
    const api = factory();
    if (typeof module !== "undefined" && module.exports) {
        module.exports = api;
    } else {
        root.PuzzleApi = api;
    }
}(typeof globalThis !== "undefined" ? globalThis : this, function () {
    class ApiError extends Error {
        constructor(message, status, code) {
            super(message);
            this.name = "ApiError";
            this.status = status;
            this.code = code;
        }
    }

    class Client {
        constructor(options) {
            const settings = options || {};
            this.endpoint = settings.endpoint || "api/index.php";
            this.fetchImpl = settings.fetchImpl || window.fetch.bind(window);
            this.csrfToken = null;
            this.csrfRequest = null;
            this.authenticated = false;
        }

        async request(path, options) {
            const settings = options || {};
            const method = settings.method || "GET";
            const headers = { Accept: "application/json" };
            const request = {
                method,
                credentials: "same-origin",
                cache: "no-store",
                headers
            };
            if (settings.keepalive === true) request.keepalive = true;

            if (settings.body !== undefined) {
                headers["Content-Type"] = "application/json";
                request.body = JSON.stringify(settings.body);
            }
            if (method !== "GET" && method !== "HEAD") {
                headers["X-CSRF-Token"] = await this.getCsrfToken();
            }

            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), settings.timeout || 7000);
            request.signal = controller.signal;
            try {
                const response = await this.fetchImpl(this.url(path, settings.query), request);
                const result = await response.json().catch(() => null);
                if (!result || typeof result !== "object") {
                    throw new ApiError("The API returned an invalid response.", response.status, "invalid_response");
                }
                if (!response.ok || result.ok !== true) {
                    const error = result.error || {};
                    throw new ApiError(
                        typeof error.message === "string" ? error.message : "The request was not accepted.",
                        response.status,
                        typeof error.code === "string" ? error.code : "request_failed"
                    );
                }

                const data = result.data || {};
                if (typeof data.csrfToken === "string") this.csrfToken = data.csrfToken;
                if (typeof data.authenticated === "boolean") this.authenticated = data.authenticated;
                if (data.loggedOut === true) {
                    this.authenticated = false;
                    this.csrfToken = null;
                }
                return data;
            } catch (error) {
                console.error("REAL ERROR:", error);
                if (error instanceof ApiError) throw error;
                if (error && error.name === "AbortError") {
                    throw new ApiError("The API request timed out. Gameplay can continue temporarily.", 0, "request_timeout");
                }
                throw new ApiError("The PHP API could not be reached. Gameplay can continue temporarily.", 0, "api_unavailable");
            } finally {
                clearTimeout(timeout);
            }
        }

        url(path, query) {
            const params = new URLSearchParams();
            params.set("path", path);
            Object.keys(query || {}).forEach((key) => params.set(key, String(query[key])));
            return `${this.endpoint}?${params.toString()}`;
        }

        async getCsrfToken() {
            if (this.csrfToken) return this.csrfToken;
            if (!this.csrfRequest) {
                this.csrfRequest = this.request("/csrf").then((data) => {
                    if (typeof data.csrfToken !== "string" || data.csrfToken.length < 32) {
                        throw new ApiError("The API did not provide a valid request token.", 0, "csrf_unavailable");
                    }
                    this.csrfToken = data.csrfToken;
                    return this.csrfToken;
                }).finally(() => {
                    this.csrfRequest = null;
                });
            }
            return this.csrfRequest;
        }

        initializeSession() {
            return this.request("/auth/session");
        }

        register(body) {
            return this.request("/users/register", { method: "POST", body });
        }

        login(body) {
            return this.request("/auth/login", { method: "POST", body });
        }

        logout() {
            return this.request("/auth/logout", { method: "POST", body: {} });
        }

        getProfile() {
            return this.request("/profile");
        }

        saveProfile(body) {
            return this.request("/profile", { method: "PATCH", body });
        }

        getPreferences() {
            return this.request("/preferences");
        }

        savePreferences(body) {
            return this.request("/preferences", { method: "PATCH", body });
        }

        startGame(body) {
            return this.request("/games/start", { method: "POST", body });
        }

        moveGame(body) {
            return this.request("/games/move", { method: "POST", body });
        }

        completeGame(body, options) {
            return this.request("/games/complete", {
                method: "POST",
                body,
                keepalive: Boolean(options && options.keepalive)
            });
        }

        pauseGame(body) {
            return this.request("/games/pause", { method: "POST", body });
        }

        resumeGame(body) {
            return this.request("/games/resume", { method: "POST", body });
        }

        abandonGame(body, options) {
            return this.request("/games/abandon", {
                method: "POST",
                body,
                keepalive: Boolean(options && options.keepalive)
            });
        }

        createPuzzle(body) {
            return this.request("/puzzles", { method: "POST", body });
        }

        getPuzzles() {
            return this.request("/puzzles");
        }

        getPuzzle(puzzleId) {
            if (!Number.isInteger(puzzleId) || puzzleId < 1) {
                return Promise.reject(new ApiError("A valid puzzle ID is required.", 0, "invalid_puzzle_id"));
            }
            return this.request(`/puzzles/${puzzleId}`);
        }

        getHistory() {
            return this.request("/history");
        }

        getDifficultyHistory() {
            return this.request("/difficulty-history");
        }

        getAnalytics() {
            return this.request("/analytics");
        }

        getLeaderboard(filters) {
            return this.request("/leaderboard", { query: filters });
        }
    }

    return { ApiError, Client };
}));
