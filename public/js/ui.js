// ── Global Double-Submit Shield ──────────────────────────────────────────
// Prevents duplicate form POST/PUT/DELETE requests caused by rapid clicks,
// double-clicks, or slow networks across the entire application.
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!form || !form.method || form.method.toUpperCase() === 'GET') {
        return;
    }

    if (form.dataset.submitting === 'true') {
        e.preventDefault();
        e.stopImmediatePropagation();
        return false;
    }

    form.dataset.submitting = 'true';

    const submitButtons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
    setTimeout(() => {
        submitButtons.forEach((btn) => {
            btn.disabled = true;
            btn.classList.add('opacity-75', 'cursor-not-allowed');
            if (btn.tagName === 'BUTTON' && !btn.dataset.originalText) {
                btn.dataset.originalText = btn.textContent;
                const text = btn.textContent.trim().toLowerCase();
                if (text.includes('approve')) {
                    btn.textContent = 'Approving…';
                } else if (text.includes('reject')) {
                    btn.textContent = 'Rejecting…';
                } else if (text.includes('discontinue')) {
                    btn.textContent = 'Discontinuing…';
                } else if (text.includes('upload') || text.includes('preview')) {
                    btn.textContent = 'Uploading…';
                } else if (text.includes('save') || text.includes('submit')) {
                    btn.textContent = 'Submitting…';
                } else {
                    btn.textContent = 'Please wait…';
                }
            }
        });
    }, 25);
}, true);

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting="true"]').forEach((form) => {
        delete form.dataset.submitting;
        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((btn) => {
            btn.disabled = false;
            btn.classList.remove('opacity-75', 'cursor-not-allowed');
            if (btn.dataset.originalText) {
                btn.textContent = btn.dataset.originalText;
                delete btn.dataset.originalText;
            }
        });
    });
});

document.addEventListener('DOMContentLoaded', () => {
    // ── Mobile nav toggle ────────────────────────────────────────────────────
    const navToggle = document.querySelector('[data-nav-toggle]');
    const navPanel  = document.querySelector('[data-nav-panel]');
    if (navToggle && navPanel) {
        navToggle.addEventListener('click', () => navPanel.classList.toggle('hidden'));
    }

    // ── Role → department/program field visibility (register form) ────────────
    const roleSelect      = document.querySelector('[data-role-select]');
    const departmentWrap  = document.querySelector('[data-department-wrap]');
    const programWrap     = document.querySelector('[data-program-wrap]');
    if (roleSelect && (departmentWrap || programWrap)) {
        const syncScopeFields = () => {
            const needsDept = roleSelect.value === 'department_head';
            const needsProg = roleSelect.value === 'program_coordinator';

            if (departmentWrap) {
                departmentWrap.classList.toggle('hidden', !needsDept);
                const sel = departmentWrap.querySelector('select');
                if (sel) {
                    sel.required = needsDept;
                    if (!needsDept) sel.value = '';
                }
            }

            if (programWrap) {
                programWrap.classList.toggle('hidden', !needsProg);
                const psel = programWrap.querySelector('select');
                if (psel) {
                    psel.required = needsProg;
                    if (!needsProg) psel.value = '';
                }
            }
        };
        roleSelect.addEventListener('change', syncScopeFields);
        syncScopeFields();
    }

    // ── Password show/hide ───────────────────────────────────────────────────
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const wrap  = button.closest('[data-password-wrap]');
            const input = wrap?.querySelector('[data-password-input]');
            if (!input) return;
            const showing  = input.type === 'text';
            input.type     = showing ? 'password' : 'text';
            button.textContent = showing ? 'Show' : 'Hide';
        });
    });

    // ── Department → Program → Year level cascading selects ─────────────────
    const departmentFilter = document.querySelector('[data-department-filter]');
    const programSelect    = document.querySelector('[data-program-select]');
    const yearSelect       = document.querySelector('[data-year-select]');
    const programsJson     = document.querySelector('[data-programs-json]');
    const yearSaved        = document.getElementById('year_level_saved');

    if (departmentFilter && programSelect && programsJson) {
        const programs = JSON.parse(programsJson.textContent || '[]');

        const fillYears = (programCode) => {
            if (!yearSelect) return;
            const savedYear = yearSaved ? yearSaved.value : '';
            yearSelect.innerHTML = '';
            if (!programCode) {
                yearSelect.append(new Option('Select program first', ''));
                return;
            }
            const years = ['1st Year', '2nd Year', '3rd Year', '4th Year'];
            yearSelect.append(new Option('Select year level', ''));
            years.forEach((label, i) => {
                const val = `${programCode}-${label.replace(' Year', '')}`;
                const opt = new Option(`${programCode} — ${label}`, val);
                yearSelect.append(opt);
            });
            if (savedYear && [...yearSelect.options].some(o => o.value === savedYear)) {
                yearSelect.value = savedYear;
            }
        };

        const fillPrograms = () => {
            const departmentId = departmentFilter.value;
            const selectedProgram = programSelect.dataset.selectedProgram || '';
            const matches = programs.filter(
                (p) => String(p.department_id) === String(departmentId)
            );
            programSelect.innerHTML = '';

            if (!departmentId) {
                programSelect.append(new Option('Select department first', ''));
                fillYears('');
                return;
            }
            if (matches.length === 0) {
                programSelect.append(new Option('No programs found', ''));
                fillYears('');
                return;
            }
            if (matches.length > 1) {
                programSelect.append(new Option('Select program', ''));
            }
            matches.forEach((p) => programSelect.append(new Option(p.name, p.id)));

            if (matches.length === 1) {
                programSelect.value = String(matches[0].id);
            } else if (
                selectedProgram &&
                matches.some((p) => String(p.id) === String(selectedProgram))
            ) {
                programSelect.value = String(selectedProgram);
            }

            // Fill years based on current program selection
            const chosen = matches.find(p => String(p.id) === String(programSelect.value));
            fillYears(chosen ? chosen.code : '');
        };

        programSelect.addEventListener('change', () => {
            const chosen = programs.find(p => String(p.id) === String(programSelect.value));
            fillYears(chosen ? chosen.code : '');
        });

        departmentFilter.addEventListener('change', fillPrograms);
        fillPrograms();
    }

    // ── Student ID input — format as YYYY-NNNNN ──────────────────────────────
    const studentIdInput = document.querySelector('[data-student-id-input]');
    if (studentIdInput) {
        const formatStudentId = (raw) => {
            let val = raw.replace(/[^\d]/g, '');
            if (val.length > 4) {
                val = val.slice(0, 4) + '-' + val.slice(4, 10);
            }
            return val;
        };

        const lookupBase = studentIdInput.getAttribute('data-student-lookup-url');
        const alreadyPrefill = studentIdInput.getAttribute('data-official-prefill') === '1';
        const statusEl = document.querySelector('[data-student-lookup-status]');
        const nameFields = document.querySelectorAll('[data-official-name]');
        let lookupTimer = null;

        const setNamesLocked = (locked) => {
            nameFields.forEach((el) => {
                el.readOnly = locked;
                el.classList.toggle('bg-maroon-50', locked);
            });
        };

        const lookupStudent = () => {
            if (!lookupBase) {
                return;
            }

            const id = studentIdInput.value.trim();
            if (!/^\d{4}-\d{4,6}$/.test(id)) {
                if (statusEl) statusEl.textContent = '';
                setNamesLocked(false);
                return;
            }

            if (statusEl) statusEl.textContent = 'Checking official list…';

            fetch(`${lookupBase}/${encodeURIComponent(id)}`, { headers: { Accept: 'application/json' } })
                .then(async (res) => {
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.found) {
                        setNamesLocked(false);
                        if (statusEl) statusEl.textContent = '';
                        return;
                    }

                    const first = document.getElementById('first_name');
                    const middle = document.getElementById('middle_name');
                    const last = document.getElementById('last_name');
                    if (first) first.value = data.first_name || '';
                    if (middle && !middle.value.trim()) middle.value = data.middle_name || '';
                    if (last) last.value = data.last_name || '';
                    setNamesLocked(true);

                    if (departmentFilter && data.department_id && !departmentFilter.value) {
                        if (programSelect && data.program_id) {
                            programSelect.dataset.selectedProgram = String(data.program_id);
                        }
                        if (yearSaved && data.year_level && !yearSaved.value) {
                            yearSaved.value = data.year_level;
                        }
                        departmentFilter.value = String(data.department_id);
                        departmentFilter.dispatchEvent(new Event('change'));
                    }

                    if (statusEl) statusEl.textContent = 'Name filled from the official student list.';
                })
                .catch(() => {
                    if (statusEl) statusEl.textContent = 'Could not check the official list right now.';
                });
        };

        const scheduleLookup = () => {
            clearTimeout(lookupTimer);
            lookupTimer = setTimeout(lookupStudent, 350);
        };

        studentIdInput.addEventListener('input', () => {
            studentIdInput.value = formatStudentId(studentIdInput.value);
            scheduleLookup();
        });

        studentIdInput.addEventListener('paste', (e) => {
            e.preventDefault();
            studentIdInput.value = formatStudentId((e.clipboardData || window.clipboardData).getData('text'));
            scheduleLookup();
        });

        if (!alreadyPrefill && studentIdInput.value) {
            lookupStudent();
        }
    }

    // ── +63 phone input ──────────────────────────────────────────────────────
    // Accepts: 09171234567 | 9171234567 | +639171234567
    // Displays: 917-123-4567  (formatted, 10 digits after +63)
    // Stored:   +639171234567 (normalised server-side)
    const phoneInput = document.querySelector('[data-phone-input]');
    if (phoneInput) {
        // Pull out exactly 10 raw digits regardless of how the user typed them
        const extractDigits = (val) => {
            let d = val.replace(/\D/g, '');
            if (d.startsWith('0'))              d = d.slice(1);   // 09xx → 9xx
            if (d.startsWith('63') && d.length > 10) d = d.slice(2); // +639xx → 9xx
            return d.slice(0, 10);
        };

        // Format 10 digits as 9xx-xxx-xxxx
        const fmt = (d) => {
            if (d.length <= 3) return d;
            if (d.length <= 6) return d.slice(0, 3) + '-' + d.slice(3);
            return d.slice(0, 3) + '-' + d.slice(3, 6) + '-' + d.slice(6);
        };

        if (phoneInput.value) {
            phoneInput.value = fmt(extractDigits(phoneInput.value));
        }

        phoneInput.addEventListener('input', () => {
            const digits   = extractDigits(phoneInput.value);
            const formatted = fmt(digits);
            phoneInput.value = formatted;
        });

        phoneInput.addEventListener('paste', (e) => {
            e.preventDefault();
            const pasted = (e.clipboardData || window.clipboardData).getData('text');
            phoneInput.value = fmt(extractDigits(pasted));
        });
    }

    // ── Multi-file attachments accumulator ───────────────────────────────────
    const attachmentsInput = document.querySelector('[data-attachments-input]');
    const attachmentsContainer = document.querySelector('[data-attachments-container]');
    const attachmentsList = document.querySelector('[data-attachments-list]');
    const attachmentsCount = document.querySelector('[data-attachments-count]');
    const attachmentsError = document.querySelector('[data-attachments-error]');

    if (attachmentsInput && attachmentsContainer && attachmentsList) {
        let dt = new DataTransfer();

        const formatSize = (bytes) => {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        };

        const showError = (msg) => {
            if (!attachmentsError) return;
            attachmentsError.textContent = msg;
            attachmentsError.classList.remove('hidden');
        };

        const clearError = () => {
            if (!attachmentsError) return;
            attachmentsError.textContent = '';
            attachmentsError.classList.add('hidden');
        };

        const renderList = () => {
            attachmentsList.innerHTML = '';
            const files = Array.from(dt.files);

            if (files.length === 0) {
                attachmentsContainer.classList.add('hidden');
                return;
            }

            attachmentsContainer.classList.remove('hidden');
            if (attachmentsCount) {
                attachmentsCount.textContent = `Selected files (${files.length} of 10)`;
            }

            files.forEach((file, index) => {
                const row = document.createElement('div');
                row.className = 'flex items-center justify-between rounded-lg border border-maroon-900/15 bg-white px-3 py-2 text-sm shadow-xs';

                const left = document.createElement('div');
                left.className = 'flex items-center gap-2 min-w-0 pr-2';

                // Paperclip icon SVG
                left.innerHTML = `
                    <svg class="h-4 w-4 shrink-0 text-maroon-700" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                    </svg>
                `;

                const nameSpan = document.createElement('span');
                nameSpan.className = 'truncate font-medium text-maroon-950';
                nameSpan.textContent = file.name;

                const sizeSpan = document.createElement('span');
                sizeSpan.className = 'shrink-0 text-xs text-maroon-800/60';
                sizeSpan.textContent = `(${formatSize(file.size)})`;

                left.appendChild(nameSpan);
                left.appendChild(sizeSpan);

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'shrink-0 rounded p-1 text-maroon-600 hover:bg-maroon-900/10 hover:text-maroon-900 focus:outline-none';
                removeBtn.setAttribute('aria-label', `Remove ${file.name}`);
                removeBtn.title = 'Remove file';
                removeBtn.innerHTML = `
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                `;

                removeBtn.addEventListener('click', () => {
                    removeFile(index);
                });

                row.appendChild(left);
                row.appendChild(removeBtn);
                attachmentsList.appendChild(row);
            });
        };

        const removeFile = (indexToRemove) => {
            const nextDt = new DataTransfer();
            Array.from(dt.files).forEach((file, idx) => {
                if (idx !== indexToRemove) {
                    nextDt.items.add(file);
                }
            });
            dt = nextDt;
            attachmentsInput.files = dt.files;
            clearError();
            renderList();
        };

        attachmentsInput.addEventListener('change', () => {
            clearError();
            const picked = Array.from(attachmentsInput.files);

            if (picked.length === 0) {
                // Cancelled dialog or empty; retain existing accumulated files
                attachmentsInput.files = dt.files;
                return;
            }

            for (const file of picked) {
                if (dt.items.length >= 10) {
                    showError('You can upload up to 10 files maximum.');
                    break;
                }
                if (file.size > 5 * 1024 * 1024) {
                    showError(`"${file.name}" exceeds the 5 MB limit.`);
                    continue;
                }
                const alreadyAdded = Array.from(dt.files).some(
                    existing => existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified
                );
                if (!alreadyAdded) {
                    dt.items.add(file);
                }
            }

            attachmentsInput.files = dt.files;
            renderList();
        });
    }

    const leaveStart = document.querySelector('[data-leave-start]');
    const leaveReturn = document.querySelector('[data-leave-return]');
    const leaveHint = document.querySelector('[data-leave-limit-hint]');

    if (leaveStart && leaveReturn) {
        const toLocalIso = (date) => {
            const y = date.getFullYear();
            const m = String(date.getMonth() + 1).padStart(2, '0');
            const d = String(date.getDate()).padStart(2, '0');
            return `${y}-${m}-${d}`;
        };
        const parseLocal = (value) => new Date(`${value}T00:00:00`);
        const formatHint = (date) => date.toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' });

        const syncLeaveLimit = () => {
            const updateFrom = leaveReturn.getAttribute('data-leave-update-from');
            if (updateFrom) {
                const currentEnd = parseLocal(updateFrom);
                const originalStartAttr = leaveReturn.getAttribute('data-leave-update-start') || (leaveStart ? leaveStart.value : null);
                const baseStart = originalStartAttr ? parseLocal(originalStartAttr) : null;

                // Minimum leave period is 1 month from original start date (Section 11)
                const min = baseStart ? new Date(baseStart) : new Date(currentEnd);
                if (baseStart) {
                    min.setMonth(min.getMonth() + 1);
                }

                // Maximum return date for early return: 1 day before current return date
                const max = new Date(currentEnd);
                max.setDate(max.getDate() - 1);

                const minValue = toLocalIso(min);
                const maxValue = toLocalIso(max);
                leaveReturn.min = minValue;
                leaveReturn.max = maxValue;
                if (leaveHint) {
                    leaveHint.textContent = `Current leave ends ${formatHint(currentEnd)}. Early return must be between ${formatHint(min)} (minimum 1 month leave) and ${formatHint(max)}.`;
                }
                if (leaveReturn.value && (leaveReturn.value < minValue || leaveReturn.value > maxValue)) {
                    leaveReturn.value = '';
                }
                return;
            }

            const extensionFrom = leaveReturn.getAttribute('data-leave-extension-from');
            if (extensionFrom) {
                const currentEnd = parseLocal(extensionFrom);
                const originalStartAttr = leaveReturn.getAttribute('data-leave-original-start') || (leaveStart ? leaveStart.value : null);
                const baseStart = originalStartAttr ? parseLocal(originalStartAttr) : currentEnd;

                // Minimum extension: 1 month from current leave end (Section 11)
                const min = parseLocal(extensionFrom);
                min.setMonth(min.getMonth() + 1);

                // Maximum total leave: 1 year (12 months) from original start date (Section 6)
                const max = new Date(baseStart);
                max.setFullYear(max.getFullYear() + 1);

                const minValue = toLocalIso(min);
                const maxValue = toLocalIso(max);
                leaveReturn.min = minValue;
                leaveReturn.max = maxValue;
                if (leaveHint) {
                    leaveHint.textContent = `Current leave ends ${formatHint(currentEnd)}. Minimum extension is 1 month: allowed return dates are ${formatHint(min)} through ${formatHint(max)} (12 months maximum).`;
                }
                if (leaveReturn.value && (leaveReturn.value < minValue || leaveReturn.value > maxValue)) {
                    leaveReturn.value = '';
                }
                return;
            }

            if (!leaveStart.value) {
                leaveStart.setCustomValidity('');
                leaveReturn.disabled = true;
                leaveReturn.removeAttribute('min');
                leaveReturn.removeAttribute('max');
                if (leaveHint) leaveHint.textContent = 'Select a start date first to unlock the allowed return date range (1 month to 12 months max).';
                return;
            }

            const minStartAttr = leaveStart.getAttribute('data-leave-min-start') || leaveStart.getAttribute('min');
            if (minStartAttr && leaveStart.value < minStartAttr) {
                const minStartObj = parseLocal(minStartAttr);
                const msg = `Start date must be on or after ${formatHint(minStartObj)} (dates from your previous non-canceled leave cannot be reused).`;
                leaveStart.setCustomValidity(msg);
                leaveReturn.disabled = true;
                leaveReturn.removeAttribute('min');
                leaveReturn.removeAttribute('max');
                if (leaveHint) leaveHint.textContent = msg;
                return;
            }

            leaveStart.setCustomValidity('');
            leaveReturn.disabled = false;

            const min = parseLocal(leaveStart.value);
            min.setMonth(min.getMonth() + 1);
            const minValue = toLocalIso(min);

            const max = parseLocal(leaveStart.value);
            const remainingAttr = leaveReturn.getAttribute('data-leave-remaining-months');
            const remainingMonths = remainingAttr !== null ? parseFloat(remainingAttr) : 12;
            if (!Number.isNaN(remainingMonths) && remainingMonths > 0 && remainingMonths < 12) {
                const wholeMonths = Math.floor(remainingMonths);
                const extraDays = Math.round((remainingMonths - wholeMonths) * 30);
                max.setMonth(max.getMonth() + wholeMonths);
                if (extraDays > 0) {
                    max.setDate(max.getDate() + extraDays);
                }
            } else {
                max.setFullYear(max.getFullYear() + 1);
            }
            const maxValue = toLocalIso(max);

            leaveReturn.min = minValue;
            leaveReturn.max = maxValue;
            if (leaveHint) {
                const capLabel = !Number.isNaN(remainingMonths) && remainingMonths < 12
                    ? `remaining ${remainingMonths} ${remainingMonths === 1 ? 'month' : 'months'} allowance`
                    : 'maximum 1 year';
                leaveHint.textContent = `Allowed return date: between ${formatHint(min)} (minimum 1 month) and ${formatHint(max)} (${capLabel}).`;
            }
            if (leaveReturn.value && leaveReturn.value > maxValue) {
                leaveReturn.value = maxValue;
            }
            if (leaveReturn.value && leaveReturn.value < minValue) {
                leaveReturn.value = minValue;
            }
        };
        leaveStart.addEventListener('change', syncLeaveLimit);
        leaveStart.addEventListener('input', syncLeaveLimit);
        leaveReturn.addEventListener('change', syncLeaveLimit);
        syncLeaveLimit();
    }

    const attachmentRows = document.querySelector('[data-attachment-rows]');
    const addAttachmentRow = document.querySelector('[data-add-attachment-row]');

    if (attachmentRows && addAttachmentRow) {
        const syncRemoveButtons = () => {
            const rows = attachmentRows.querySelectorAll('[data-attachment-row]');
            rows.forEach((row) => {
                const btn = row.querySelector('[data-remove-attachment-row]');
                if (btn) btn.classList.toggle('hidden', rows.length < 2);
            });
        };

        addAttachmentRow.addEventListener('click', () => {
            const rows = attachmentRows.querySelectorAll('[data-attachment-row]');
            if (rows.length >= 10) return;
            const clone = rows[0].cloneNode(true);
            clone.querySelectorAll('select').forEach((el) => { el.selectedIndex = 0; });
            clone.querySelectorAll('input[type="file"]').forEach((el) => { el.value = ''; });
            attachmentRows.appendChild(clone);
            syncRemoveButtons();
        });

        attachmentRows.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-remove-attachment-row]');
            if (!btn) return;
            const rows = attachmentRows.querySelectorAll('[data-attachment-row]');
            if (rows.length < 2) return;
            btn.closest('[data-attachment-row]')?.remove();
            syncRemoveButtons();
        });

        syncRemoveButtons();
    }

    const grammarBox = document.querySelector('[data-grammar-check]');
    if (grammarBox) {
        const source = grammarBox.querySelector('[data-grammar-source]');
        const examplesToggle = grammarBox.querySelector('[data-reason-examples-toggle]');
        const examples = grammarBox.querySelector('[data-reason-examples]');
        examplesToggle?.addEventListener('click', () => {
            examples?.classList.toggle('hidden');
        });
        grammarBox.querySelectorAll('[data-reason-example]').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (source) source.value = btn.getAttribute('data-reason-text') || '';
                examples?.classList.add('hidden');
            });
        });
        const paraphraseBtn = grammarBox.querySelector('[data-paraphrase-run]');
        const btnLabel = grammarBox.querySelector('[data-btn-label]');
        const status = grammarBox.querySelector('[data-grammar-status]');
        const preview = grammarBox.querySelector('[data-grammar-preview]');
        const suggested = grammarBox.querySelector('[data-grammar-suggested]');
        const acceptBtn = grammarBox.querySelector('[data-grammar-accept]');
        const keepBtn = grammarBox.querySelector('[data-grammar-keep]');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const url = grammarBox.getAttribute('data-grammar-url');
        const reasonPurpose = grammarBox.getAttribute('data-reason-purpose') || 'leave';

        const setStatus = (text, isError = false) => {
            if (!status) return;
            status.textContent = text || '';
            status.classList.toggle('hidden', !text);
            status.classList.toggle('text-red-700', isError);
            status.classList.toggle('text-maroon-700', !isError);
        };

        let waitTimer = null;

        paraphraseBtn?.addEventListener('click', async () => {
            const text = (source?.value || '').trim();
            if (!text) {
                setStatus('Please write a brief reason first, then tap polish.', true);
                return;
            }

            paraphraseBtn.disabled = true;
            if (btnLabel) btnLabel.textContent = 'Polishing wording…';
            setStatus('✨ Polishing your sentences with AI… please wait a few seconds.');
            preview?.classList.add('hidden');

            // Friendly progressive update if it takes a bit of time
            waitTimer = setTimeout(() => {
                setStatus('✨ Still polishing your wording, almost ready…');
            }, 4500);

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ text, mode: 'paraphrase', purpose: reasonPurpose }),
                });
                clearTimeout(waitTimer);

                const data = await response.json().catch(() => ({}));
                if (!response.ok) {
                    let friendlyMsg = data.message;
                    if (response.status === 419) {
                        friendlyMsg = 'Your session has expired. Please refresh the page and try again.';
                    } else if (response.status === 429) {
                        friendlyMsg = 'Request limit reached. Please wait a moment before trying again.';
                    } else if (response.status === 403 || response.status === 401) {
                        friendlyMsg = data.message || 'Your form link or session has expired. Please refresh or request a new code.';
                    } else if (!friendlyMsg || response.status >= 500) {
                        friendlyMsg = 'The AI assistant is temporarily unavailable. You can still submit your own wording.';
                    }
                    setStatus(friendlyMsg, true);
                    return;
                }
                if (!data.changed) {
                    setStatus('Your reason is already clear and formal!');
                    return;
                }
                if (suggested) suggested.textContent = data.suggested;
                preview?.classList.remove('hidden');
                setStatus('Formal wording ready. Review the suggestion below.');
            } catch (e) {
                clearTimeout(waitTimer);
                setStatus('The AI assistant is temporarily unavailable. You can still submit your own wording or pick an example above.', true);
            } finally {
                clearTimeout(waitTimer);
                paraphraseBtn.disabled = false;
                if (btnLabel) btnLabel.textContent = '✨ Polish & make formal';
            }
        });

        acceptBtn?.addEventListener('click', () => {
            if (source && suggested) source.value = suggested.textContent || source.value;
            preview?.classList.add('hidden');
            setStatus('Suggested wording applied. You can still edit it.');
        });

        keepBtn?.addEventListener('click', () => {
            preview?.classList.add('hidden');
            setStatus('Kept your original wording.');
        });
    }
});
