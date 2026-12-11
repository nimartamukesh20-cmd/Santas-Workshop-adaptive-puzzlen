(function () {
    "use strict";

    const api = window.workshopApi;
    const $ = (id) => document.getElementById(id);
    const state = $("account-status");
    const dashboard = $("account-dashboard");

    function showAccountMessage(message) {
        state.textContent = message;
    }

    function setFormBusy(form, busy) {
        form.querySelectorAll("button[type=submit]").forEach((button) => {
            button.disabled = busy;
        });
    }

    function apiMessage(error) {
        if (error.code === "database_unavailable" || error.code === "manual_sql_required") {
            return `${error.message} Account and saved-result features are unavailable; play continues in temporary memory only.`;
        }
        return error.message || "The request could not be completed.";
    }

    function formatDate(value) {
        const date = new Date(value);
        return Number.isNaN(date.getTime()) ? "Unknown" : date.toLocaleString();
    }

    function formatTime(value) {
        const seconds = Number(value);
        if (!Number.isFinite(seconds) || seconds < 0) return "—";
        const minutes = Math.floor(seconds / 60);
        return `${String(minutes).padStart(2, "0")}:${String(Math.floor(seconds % 60)).padStart(2, "0")}`;
    }

    function addCell(row, value) {
        const cell = document.createElement("td");
        cell.textContent = value === null || value === undefined ? "—" : String(value);
        row.appendChild(cell);
    }

    function renderHistory(data) {
        const body = $("history-rows");
        body.replaceChildren();
        const rows = Array.isArray(data.history) ? data.history : [];
        if (!rows.length) {
            const row = body.insertRow();
            const cell = row.insertCell();
            cell.colSpan = 6;
            cell.textContent = "No saved games yet.";
            return;
        }
        rows.forEach((game) => {
            const row = body.insertRow();
            addCell(row, formatDate(game.completedAt || game.startedAt));
            addCell(row, `${game.boardSize} × ${game.boardSize}`);
            addCell(row, game.difficulty);
            addCell(row, game.status === "completed" ? formatTime(game.elapsedSeconds) : "—");
            addCell(row, game.moveCount);
            addCell(row, game.status);
        });
    }

    function renderDifficultyHistory(data) {
        const list = $("difficulty-history");
        list.replaceChildren();
        const entries = Array.isArray(data.history) ? data.history : [];
        if (!entries.length) {
            const item = document.createElement("li");
            item.textContent = "No recorded difficulty changes.";
            list.appendChild(item);
            return;
        }
        entries.forEach((entry) => {
            const item = document.createElement("li");
            item.textContent = `${formatDate(entry.createdAt)}: ${entry.fromDifficulty} → ${entry.toDifficulty} (${entry.reason || "last three completed runs"})`;
            list.appendChild(item);
        });
    }

    function renderAnalytics(data) {
        const summary = $("analytics-summary");
        summary.replaceChildren();
        const analytics = data.analytics || {};
        const values = [
            ["Completed games", analytics.completedGames],
            ["Average completion", analytics.averageElapsedSeconds === null
                ? "—"
                : formatTime(analytics.averageElapsedSeconds)],
            ["Average moves", analytics.averageMoves === null
                ? "—"
                : Number(analytics.averageMoves).toFixed(1)],
            ["Best efficiency", analytics.bestPerformance === null
                ? "—"
                : Number(analytics.bestPerformance).toFixed(2)]
        ];
        values.forEach(([label, value]) => {
            const card = document.createElement("div");
            const strong = document.createElement("strong");
            strong.textContent = value === null || value === undefined ? "0" : String(value);
            const caption = document.createElement("span");
            caption.textContent = label;
            card.append(strong, caption);
            summary.appendChild(card);
        });
    }

    function renderLeaderboard(data) {
        const body = $("leaderboard-rows");
        body.replaceChildren();
        const entries = Array.isArray(data.entries) ? data.entries : [];
        if (!entries.length) {
            const row = body.insertRow();
            const cell = row.insertCell();
            cell.colSpan = 5;
            cell.textContent = "No completed games match this group.";
            return;
        }
        entries.forEach((entry) => {
            const row = body.insertRow();
            addCell(row, entry.rank);
            addCell(row, entry.displayName);
            addCell(row, formatTime(entry.elapsedSeconds));
            addCell(row, entry.moveCount);
            addCell(row, formatDate(entry.completedAt));
        });
    }

    async function loadAccountData() {
        const results = await Promise.allSettled([
            api.getProfile(),
            api.getPreferences(),
            api.getHistory(),
            api.getDifficultyHistory(),
            api.getAnalytics()
        ]);
        let failed = false;
        const [profile, preferences, history, progression, analytics] = results;
        if (profile.status === "fulfilled" && profile.value.profile) {
            const value = profile.value.profile;
            $("account-email").textContent = value.email || "";
            $("display-name").value = value.displayName || "";
        } else {
            failed = true;
        }
        if (preferences.status === "fulfilled" && preferences.value.preferences) {
            const value = preferences.value.preferences;
            $("preferred-theme").value = value.theme || "winter";
            $("preferred-size").value = String(value.boardSize || 4);
            if (typeof window.applyPuzzlePreferences === "function") {
                window.applyPuzzlePreferences(value);
            }
        } else {
            failed = true;
        }
        if (history.status === "fulfilled") renderHistory(history.value);
        else failed = true;
        if (progression.status === "fulfilled") renderDifficultyHistory(progression.value);
        else failed = true;
        if (analytics.status === "fulfilled") renderAnalytics(analytics.value);
        else failed = true;
        const firstFailure = results.find((result) => result.status === "rejected");
        showAccountMessage(failed
            ? `Some saved account data could not be loaded. ${firstFailure ? apiMessage(firstFailure.reason) : "The API returned incomplete data."}`
            : "Account data loaded from the API.");
    }

    window.refreshAccountData = () => {
        return loadAccountData().catch((error) => showAccountMessage(apiMessage(error)));
    };

    function showSignedIn(user) {
        api.authenticated = true;
        $("login-form").hidden = true;
        $("register-form").hidden = true;
        dashboard.hidden = false;
        if (user && user.email) $("account-email").textContent = user.email;
        loadAccountData().catch((error) => showAccountMessage(apiMessage(error)));
    }

    function showSignedOut() {
        api.authenticated = false;
        $("login-form").hidden = false;
        $("register-form").hidden = false;
        dashboard.hidden = true;
    }

    async function runAuth(form, action) {
        setFormBusy(form, true);
        const values = Object.fromEntries(new FormData(form).entries());
        try {
            const data = await action(values);
            form.reset();
            showSignedIn(data.user || {});
            showAccountMessage("Signed in. Saved account features are available when the database API is configured.");
        } catch (error) {
            showAccountMessage(apiMessage(error));
        } finally {
            setFormBusy(form, false);
        }
    }

    $("login-form").addEventListener("submit", (event) => {
        event.preventDefault();
        runAuth(event.currentTarget, (values) => api.login(values));
    });

    $("register-form").addEventListener("submit", (event) => {
        event.preventDefault();
        runAuth(event.currentTarget, (values) => api.register(values));
    });

    $("logout").addEventListener("click", async () => {
        try {
            const abandoned = typeof window.abandonActiveGame === "function"
                ? await window.abandonActiveGame("signed out")
                : true;
            await api.logout();
            showSignedOut();
            showAccountMessage(abandoned
                ? "You have signed out. Any in-progress game was not counted as completed."
                : "You have signed out, but the server could not confirm that the active game was marked abandoned.");
        } catch (error) {
            showAccountMessage(apiMessage(error));
        }
    });

    $("profile-form").addEventListener("submit", async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        setFormBusy(form, true);
        try {
            const data = await api.saveProfile({ displayName: $("display-name").value.trim() });
            if (data.profile && data.profile.displayName) $("display-name").value = data.profile.displayName;
            showAccountMessage("Profile saved.");
        } catch (error) {
            showAccountMessage(apiMessage(error));
        } finally {
            setFormBusy(form, false);
        }
    });

    $("preferences-form").addEventListener("submit", async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        setFormBusy(form, true);
        const preferences = {
            theme: $("preferred-theme").value,
            boardSize: Number($("preferred-size").value)
        };
        try {
            const data = await api.savePreferences(preferences);
            const saved = data.preferences || preferences;
            $("preferred-theme").value = saved.theme;
            $("preferred-size").value = String(saved.boardSize);
            if (typeof window.applyPuzzlePreferences === "function") {
                window.applyPuzzlePreferences(saved);
            }
            showAccountMessage("Preferences saved.");
        } catch (error) {
            showAccountMessage(apiMessage(error));
        } finally {
            setFormBusy(form, false);
        }
    });

    $("refresh-account-data").addEventListener("click", () => {
        loadAccountData().catch((error) => showAccountMessage(apiMessage(error)));
    });

    $("leaderboard-form").addEventListener("submit", async (event) => {
        event.preventDefault();
        const filters = {
            boardSize: $("leaderboard-size").value,
            difficulty: $("leaderboard-difficulty").value,
            period: $("leaderboard-period").value
        };
        $("leaderboard-status").textContent = "Loading leaderboard…";
        try {
            const data = await api.getLeaderboard(filters);
            renderLeaderboard(data);
            $("leaderboard-status").textContent =
                `Showing ${data.entries.length} result(s) for ${filters.boardSize} × ${filters.boardSize}, ${filters.difficulty}, ${filters.period}.`;
        } catch (error) {
            $("leaderboard-status").textContent = apiMessage(error);
        }
    });

    showSignedOut();
    api.initializeSession().then((data) => {
        if (data.authenticated === true) {
            showSignedIn(data.user || {});
        } else {
            showAccountMessage("Sign in to manage your profile and saved game history.");
        }
    }).catch((error) => {
        showAccountMessage(`${apiMessage(error)} Games can still be played temporarily.`);
    });
}());
