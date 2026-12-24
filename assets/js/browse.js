/**
 * Live Project Filtering Script (assets/js/browse.js)
 * Assigned to: Biruktawit (Branch: feature/biruktawit-browse)
 *
 * Connects the filter inputs on browse_projects.php to api/projects.php via fetch(),
 * rendering matching open project cards dynamically without reloading the page.
 */

document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('projects-container');
    const summaryEl = document.getElementById('results-summary');
    const form      = document.getElementById('browse-filter-form');

    if (!container || !form) {
        return;
    }

    const apiUrl   = container.getAttribute('data-api-url') || '/opportunity-platform/api/projects.php';
    const baseUrl  = container.getAttribute('data-base-url') || '/opportunity-platform';
    const userRole = container.getAttribute('data-user-role') || 'guest';

    const inputQ         = document.getElementById('filter-q');
    const inputSkill     = document.getElementById('filter-skill');
    const inputMaxBudget = document.getElementById('filter-max-budget');
    const inputDeadline  = document.getElementById('filter-deadline');
    const selectSort     = document.getElementById('filter-sort');
    const btnClear       = document.getElementById('btn-clear-filters');

    let debounceTimer    = null;
    let activeController = null;

    /**
     * Escapes special HTML characters to prevent XSS when rendering API text.
     */
    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /**
     * Formats a numeric budget cleanly in ETB (e.g., "ETB 2,500.00").
     */
    function formatBudget(amount) {
        const num = Number(amount);
        if (Number.isNaN(num)) {
            return 'ETB 0.00';
        }
        return 'ETB ' + num.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    /**
     * Formats YYYY-MM-DD deadline into a readable date and urgency hint.
     */
    function formatDeadlineInfo(dateStr) {
        if (!dateStr) {
            return { label: 'Flexible', cssClass: '' };
        }
        const parts = dateStr.split('-').map(Number);
        if (parts.length !== 3 || parts.some(Number.isNaN)) {
            return { label: escapeHtml(dateStr), cssClass: '' };
        }

        const deadlineDate = new Date(parts[0], parts[1] - 1, parts[2]);
        const today = new Date();
        today.setHours(0, 0, 0, 0);

        const diffMs   = deadlineDate.getTime() - today.getTime();
        const diffDays = Math.round(diffMs / 86400000);

        const formatted = deadlineDate.toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
        });

        if (diffDays < 0) {
            return { label: formatted + ' (Past due)', cssClass: 'deadline-urgent' };
        }
        if (diffDays === 0) {
            return { label: formatted + ' (Due today)', cssClass: 'deadline-urgent' };
        }
        if (diffDays <= 3) {
            return {
                label: formatted + ' (' + diffDays + (diffDays === 1 ? ' day left)' : ' days left)'),
                cssClass: 'deadline-soon',
            };
        }
        return { label: formatted + ' (' + diffDays + ' days left)', cssClass: '' };
    }

    /**
     * Truncates long project descriptions cleanly for card previews.
     */
    function truncateText(text, maxLength) {
        const clean = String(text ?? '').trim();
        if (clean.length <= maxLength) {
            return clean;
        }
        return clean.slice(0, maxLength).trimEnd() + '...';
    }

    /**
     * Collects current filter values from the form.
     */
    function getFilterParams() {
        const params = new URLSearchParams();
        const q         = inputQ ? inputQ.value.trim() : '';
        const skill     = inputSkill ? inputSkill.value.trim() : '';
        const maxBudget = inputMaxBudget ? inputMaxBudget.value.trim() : '';
        const deadline  = inputDeadline ? inputDeadline.value.trim() : '';
        const sort      = selectSort ? selectSort.value.trim() : 'newest';

        if (q !== '') params.set('q', q);
        if (skill !== '') params.set('skill', skill);
        if (maxBudget !== '') params.set('max_budget', maxBudget);
        if (deadline !== '') params.set('deadline', deadline);
        if (sort !== '' && sort !== 'newest') params.set('sort', sort);

        return params;
    }

    /**
     * Syncs active highlight state on the quick skill filter chips.
     */
    function syncSkillChips() {
        const activeSkill = (inputSkill ? inputSkill.value.trim() : '').toLowerCase();
        const chips = form.querySelectorAll('[data-skill-chip]');
        chips.forEach(function (chip) {
            const chipSkill = (chip.getAttribute('data-skill-chip') || '').toLowerCase();
            const isActive = activeSkill !== '' && chipSkill === activeSkill;
            chip.classList.toggle('active', isActive);
            chip.setAttribute('aria-pressed', String(isActive));
        });
    }

    /**
     * Updates the browser address bar query string without reloading the page.
     */
    function syncBrowserUrl(params) {
        if (!window.history || typeof window.history.replaceState !== 'function') {
            return;
        }
        const queryStr = params.toString();
        const newUrl   = window.location.pathname + (queryStr ? '?' + queryStr : '');
        window.history.replaceState(null, '', newUrl);
    }

    /**
     * Shows shimmering skeleton cards while fetching results.
     */
    function renderLoading() {
        if (summaryEl) {
            summaryEl.textContent = 'Searching open projects...';
        }
        container.innerHTML =
            '<div class="skeleton-card" aria-hidden="true"></div>' +
            '<div class="skeleton-card" aria-hidden="true"></div>';
    }

    /**
     * Renders an error state with a retry button.
     */
    function renderError(message) {
        if (summaryEl) {
            summaryEl.textContent = 'Unable to load projects.';
        }
        container.innerHTML =
            '<div class="card browse-state-box" role="alert">' +
                '<h2>Something Went Wrong</h2>' +
                '<p class="text-muted">' + escapeHtml(message) + '</p>' +
                '<button type="button" class="btn btn-outline" data-retry-fetch>Try Again</button>' +
            '</div>';
    }

    /**
     * Builds the role-aware action button for each project card.
     */
    function buildActionHtml(project, effectiveRole) {
        const applyUrl = baseUrl + '/apply.php?project_id=' + encodeURIComponent(project.id);

        if (effectiveRole === 'student') {
            if (project.already_applied) {
                const statusText = String(project.my_application_status || 'pending').replace(/_/g, ' ');
                return '<a href="' + escapeHtml(baseUrl + '/student/dashboard.php') + '" class="applied-pill">' +
                    'Applied (' + escapeHtml(statusText) + ') &rarr;' +
                '</a>';
            }
            return '<a href="' + escapeHtml(applyUrl) + '" class="btn btn-student btn-sm">Apply Now</a>';
        }

        if (effectiveRole === 'business') {
            return '<span class="business-note-pill">Student Application Only</span>';
        }

        // Guest visitor: links to apply.php (which prompts login)
        return '<a href="' + escapeHtml(applyUrl) + '" class="btn btn-primary btn-sm">Apply Now</a>';
    }

    /**
     * Renders the fetched project list into #projects-container.
     */
    function renderProjects(projects, effectiveRole) {
        const hasFilters = Boolean(
            (inputQ && inputQ.value.trim() !== '') ||
            (inputSkill && inputSkill.value.trim() !== '') ||
            (inputMaxBudget && inputMaxBudget.value.trim() !== '') ||
            (inputDeadline && inputDeadline.value.trim() !== '')
        );

        if (summaryEl) {
            const countText = projects.length === 1 ? '1 open project' : projects.length + ' open projects';
            const activeSkillLabel = inputSkill && inputSkill.value.trim() !== ''
                ? ' for skill "' + inputSkill.value.trim() + '"'
                : '';
            summaryEl.innerHTML = 'Showing <strong>' + escapeHtml(countText) + '</strong>' + escapeHtml(activeSkillLabel);
        }

        if (!projects.length) {
            container.innerHTML =
                '<div class="card browse-state-box">' +
                    '<h2>' + (hasFilters ? 'No Matching Projects Found' : 'No Open Projects Yet') + '</h2>' +
                    '<p class="text-muted">' +
                        (hasFilters
                            ? 'Try broadening your keyword, increasing the maximum budget, or clearing your skill and deadline filters.'
                            : 'Local businesses have not published any open micro-projects yet. Check back soon!') +
                    '</p>' +
                    (hasFilters
                        ? '<button type="button" class="btn btn-outline" data-reset-all>Reset All Filters</button>'
                        : '') +
                '</div>';
            return;
        }

        const cardsHtml = projects.map(function (project) {
            const deadlineInfo = formatDeadlineInfo(project.deadline);
            const locationPart = project.business_location
                ? ' &middot; ' + escapeHtml(project.business_location)
                : '';
            const categoryPart = project.business_category
                ? ' &middot; ' + escapeHtml(project.business_category)
                : '';

            const skillsHtml = Array.isArray(project.skills) && project.skills.length
                ? '<div class="skill-tags">' +
                    project.skills.map(function (skill) {
                        return '<button type="button" class="card-skill-btn" data-card-skill="' +
                            escapeHtml(skill) + '" title="Filter by ' + escapeHtml(skill) + '">' +
                            escapeHtml(skill) +
                        '</button>';
                    }).join('') +
                  '</div>'
                : '<p class="text-muted" style="font-size: 0.84rem; margin: 0;">No specific skills listed</p>';

            const applicantCount = Number(project.applicant_count) || 0;
            const applicantText  = applicantCount === 1 ? '1 applicant' : applicantCount + ' applicants';

            return (
                '<article class="card project-browse-card">' +
                    '<div>' +
                        '<div class="project-card-top">' +
                            '<h2 class="project-card-title">' + escapeHtml(project.title) + '</h2>' +
                            '<span class="budget-badge">' + escapeHtml(formatBudget(project.budget)) + '</span>' +
                        '</div>' +
                        '<p class="company-line">' +
                            '<strong>' + escapeHtml(project.company_name) + '</strong>' +
                            categoryPart +
                            locationPart +
                        '</p>' +
                        '<p class="project-excerpt">' +
                            escapeHtml(truncateText(project.description, 190)) +
                        '</p>' +
                        skillsHtml +
                    '</div>' +
                    '<div>' +
                        '<div class="project-card-meta">' +
                            '<span class="deadline-tag ' + escapeHtml(deadlineInfo.cssClass) + '">' +
                                'Deadline: ' + escapeHtml(deadlineInfo.label) +
                            '</span>' +
                            '<span>' + escapeHtml(applicantText) + '</span>' +
                        '</div>' +
                        '<div class="project-card-actions">' +
                            '<span class="text-muted" style="font-size: 0.8rem;">Status: Open</span>' +
                            buildActionHtml(project, effectiveRole) +
                        '</div>' +
                    '</div>' +
                '</article>'
            );
        }).join('');

        container.innerHTML = cardsHtml;
    }

    /**
     * Fetches filtered open projects from api/projects.php using the Fetch API.
     */
    async function loadProjects() {
        const params = getFilterParams();
        syncSkillChips();
        syncBrowserUrl(params);

        // Cancel any previous in-flight request so rapid typing never shows stale results
        if (activeController) {
            activeController.abort();
        }
        activeController = new AbortController();

        renderLoading();

        const requestUrl = apiUrl + (params.toString() ? '?' + params.toString() : '');

        try {
            const response = await fetch(requestUrl, {
                method: 'GET',
                headers: { Accept: 'application/json' },
                signal: activeController.signal,
            });

            if (!response.ok) {
                throw new Error('Server returned status ' + response.status + '.');
            }

            const payload = await response.json();
            if (!payload || payload.status !== 'ok' || !Array.isArray(payload.projects)) {
                throw new Error((payload && payload.message) || 'Unexpected response format from API.');
            }

            renderProjects(payload.projects, payload.user_role || userRole);
        } catch (error) {
            if (error && error.name === 'AbortError') {
                return;
            }
            renderError(error && error.message ? error.message : 'Network error while loading projects.');
        }
    }

    /**
     * Debounces rapid keyboard input before firing a Fetch request.
     */
    function scheduleLoad(delayMs) {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(loadProjects, delayMs);
    }

    /**
     * Resets all filter fields back to defaults and reloads all open projects.
     */
    function resetFilters() {
        if (inputQ) inputQ.value = '';
        if (inputSkill) inputSkill.value = '';
        if (inputMaxBudget) inputMaxBudget.value = '';
        if (inputDeadline) inputDeadline.value = '';
        if (selectSort) selectSort.value = 'newest';
        loadProjects();
    }

    // Prevent full-page submit when pressing Enter inside a filter input
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        loadProjects();
    });

    // Live filtering on input/change events
    if (inputQ) {
        inputQ.addEventListener('input', function () { scheduleLoad(250); });
    }
    if (inputMaxBudget) {
        inputMaxBudget.addEventListener('input', function () { scheduleLoad(250); });
    }
    if (inputDeadline) {
        inputDeadline.addEventListener('change', loadProjects);
    }
    if (selectSort) {
        selectSort.addEventListener('change', loadProjects);
    }
    if (btnClear) {
        btnClear.addEventListener('click', resetFilters);
    }

    // Quick skill filter chips (toggle on/off)
    form.addEventListener('click', function (event) {
        const chip = event.target.closest('[data-skill-chip]');
        if (!chip || !inputSkill) {
            return;
        }
        const clickedSkill = chip.getAttribute('data-skill-chip') || '';
        const isAlreadyActive = inputSkill.value.trim().toLowerCase() === clickedSkill.toLowerCase();
        inputSkill.value = isAlreadyActive ? '' : clickedSkill;
        loadProjects();
    });

    // Delegate clicks inside #projects-container (skill tags on cards, reset, retry)
    container.addEventListener('click', function (event) {
        const cardSkillBtn = event.target.closest('[data-card-skill]');
        if (cardSkillBtn && inputSkill) {
            inputSkill.value = cardSkillBtn.getAttribute('data-card-skill') || '';
            loadProjects();
            return;
        }

        if (event.target.closest('[data-reset-all]')) {
            resetFilters();
            return;
        }

        if (event.target.closest('[data-retry-fetch]')) {
            loadProjects();
        }
    });

    // Initial load when browse_projects.php opens
    loadProjects();
});