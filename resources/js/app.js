import './calendario.js';

document.querySelectorAll('[data-convocatoria-form]').forEach((form) => {
    const lookupTemplate = form.dataset.plazaLookupUrl;
    const suggestionsUrl = form.dataset.plazaSuggestionsUrl;

    if (!lookupTemplate) {
        return;
    }

    const message = form.querySelector('[data-plaza-lookup-message]');
    const showLookupMessage = (text, isError = false) => {
        if (!message) {
            return;
        }

        message.textContent = text;
        message.hidden = false;
        message.classList.toggle('text-red-700', isError);
        message.classList.toggle('text-emerald-700', !isError);
    };
    const copyCatalogData = (fieldset, data) => {
        const categoryField = fieldset.dataset.tipoPersonal === 'Docente' && fieldset.dataset.tipoConcurso === 'Cerrada'
            ? 'categoria_aspirada'
            : fieldset.dataset.tipoPersonal === 'No docente' && fieldset.dataset.tipoConcurso === 'Cerrada'
                ? 'categoria_vacante'
                : 'categoria_nivel';
        const fieldNames = {
            categoria: categoryField,
            clave_presupuestal: 'clave_presupuestal',
            descripcion_plaza: 'descripcion_plaza',
            horas: 'horas',
            jornada_dias: 'jornada_dias',
            horario_laboral: 'horario_laboral',
            jornada_horario: 'jornada_horario',
            area_conocimiento: 'area_conocimiento',
            area_materia: 'area_materia',
            grupo_puesto: 'grupo_puesto',
            adscripcion: 'adscripcion',
            departamento_adscripcion: 'departamento_adscripcion',
            perfil_academico: 'perfil_academico',
            requisitos_reglamentarios: 'requisitos_reglamentarios',
            periodo_contratacion: 'periodo_contratacion',
            escolaridad_minima: 'escolaridad_minima',
            competencias: 'competencias',
            requisitos_ingreso: 'requisitos_ingreso',
            salario: 'salario',
        };

        Object.entries(fieldNames).forEach(([catalogField, detailField]) => {
            const value = catalogField === 'jornada_horario'
                ? [data.horas && `${data.horas} horas`, data.jornada_dias, data.horario_laboral].filter(Boolean).join(' · ')
                : data[catalogField];
            const target = fieldset.querySelector(`[name="detalles[${detailField}]"]`);

            if (target && value !== undefined) {
                target.value = value ?? '';
            }
        });

        const assignments = fieldset.querySelectorAll('[name="detalles[asignaturas][]"]');
        assignments.forEach((assignment) => {
            assignment.value = '';
        });
        (Array.isArray(data.asignaturas) ? data.asignaturas : []).forEach((assignment, index) => {
            if (assignments[index] && assignment) {
                assignments[index].value = assignment;
            }
        });

        const previewFields = {
            categoria: data.categoria,
            descripcion_plaza: data.descripcion_plaza,
            horas: data.horas,
            area_conocimiento: data.area_conocimiento,
            area_materia: data.area_materia,
            asignaturas: Array.isArray(data.asignaturas) ? data.asignaturas.join(', ') : null,
            jornada_dias: data.jornada_dias,
            horario_laboral: data.horario_laboral,
            periodo_contratacion: data.periodo_contratacion,
            adscripcion: data.adscripcion,
            departamento_adscripcion: data.departamento_adscripcion,
            perfil_academico: data.perfil_academico,
            requisitos_reglamentarios: data.requisitos_reglamentarios,
        };

        Object.entries(previewFields).forEach(([field, value]) => {
            const preview = fieldset.querySelector(`[data-catalog-preview="${field}"]`);

            if (preview instanceof HTMLInputElement || preview instanceof HTMLTextAreaElement) {
                preview.value = value || 'Por definir';
            } else if (preview) {
                preview.textContent = value || 'Por definir';
            }
        });
    };

    const catalogLookupKeys = new WeakMap();
    const loadCatalogValues = async (input) => {
        const key = input.value.trim();
        const fieldset = input.closest('fieldset[data-convocatoria-details]');

        if (!key || !fieldset) {
            return;
        }

        if (catalogLookupKeys.get(input) === key) {
            return;
        }
        catalogLookupKeys.set(input, key);

        try {
            const lookupUrl = new URL(
                lookupTemplate.replace('__clave__', encodeURIComponent(key)),
                window.location.origin,
            );
            lookupUrl.searchParams.set('tipo_personal', fieldset.dataset.tipoPersonal || 'Docente');
            const response = await fetch(lookupUrl, {
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json();

            if (input.value.trim() !== key) {
                if (catalogLookupKeys.get(input) === key) {
                    catalogLookupKeys.delete(input);
                }

                return;
            }

            if (!response.ok) {
                catalogLookupKeys.delete(input);
                showLookupMessage(payload.message || 'No se encontró la clave en el catálogo vigente.', true);

                return;
            }

            copyCatalogData(fieldset, payload.data);

            showLookupMessage('Se cargaron los datos de plaza y salario del catálogo vigente.');
        } catch {
            if (catalogLookupKeys.get(input) === key) {
                catalogLookupKeys.delete(input);
            }
            showLookupMessage('No se pudo consultar el catálogo. Verifica tu conexión e inténtalo de nuevo.', true);
        }
    };

    form.querySelectorAll('[data-plaza-catalog-key]').forEach((input) => {
        input.addEventListener('change', () => loadCatalogValues(input));
        if (
            input.value.trim()
            && !form.hasAttribute('data-automatic-teaching-creation')
            && !form.hasAttribute('data-preserve-catalog-values')
        ) {
            loadCatalogValues(input);
        }
    });

    const assignmentFields = form.querySelectorAll('[data-plaza-assignment]');
    if (assignmentFields.length > 0) {
        form.addEventListener('submit', () => {
            assignmentFields.forEach((field) => {
                field.disabled = !field.value.trim();
            });
        });
    }

    const suggestionInputs = form.querySelectorAll('[data-plaza-suggestions]');

    if (suggestionsUrl && suggestionInputs.length > 0) {
        suggestionInputs.forEach((suggestionInput) => {
            if (!(suggestionInput instanceof HTMLInputElement)) {
                return;
            }

            const panelId = suggestionInput.getAttribute('aria-controls');
            const suggestionPanel = panelId ? form.querySelector(`#${panelId}`) : null;

            if (!(suggestionPanel instanceof HTMLElement)) {
                return;
            }

            let suggestionTimeout = null;
            let activeSuggestionRequest = null;
            const suggestionButtons = () => Array.from(
                suggestionPanel.querySelectorAll('button[role="option"]'),
            );
            const closeSuggestions = () => {
                suggestionPanel.hidden = true;
                suggestionInput.setAttribute('aria-expanded', 'false');
            };
            const openSuggestions = () => {
                suggestionPanel.hidden = false;
                suggestionInput.setAttribute('aria-expanded', 'true');
            };
            const closeSuggestionsWhenFocusLeaves = () => {
                window.setTimeout(() => {
                    if (
                        document.activeElement === suggestionInput
                        || suggestionPanel.contains(document.activeElement)
                    ) {
                        return;
                    }

                    window.clearTimeout(suggestionTimeout);
                    activeSuggestionRequest?.abort();
                    activeSuggestionRequest = null;
                    closeSuggestions();
                }, 0);
            };
            const selectSuggestion = (plaza) => {
                suggestionInput.value = plaza.clave_presupuestal;
                closeSuggestions();
                suggestionInput.focus();
                suggestionInput.dispatchEvent(new Event('change', { bubbles: true }));
            };
            const showNoSuggestions = () => {
                const message = document.createElement('div');
                message.setAttribute('role', 'option');
                message.setAttribute('aria-disabled', 'true');
                message.className = 'px-3 py-2 text-sm text-gray-500';
                message.textContent = 'No se encontraron plazas disponibles.';
                suggestionPanel.append(message);
                openSuggestions();
            };
            const loadSuggestions = () => {
                window.clearTimeout(suggestionTimeout);
                activeSuggestionRequest?.abort();
                activeSuggestionRequest = null;

                const search = suggestionInput.value.trim();
                suggestionPanel.replaceChildren();

                const fieldset = suggestionInput.closest('fieldset[data-convocatoria-details]');
                const personnelType = fieldset?.dataset.tipoPersonal || 'Docente';

                suggestionTimeout = window.setTimeout(async () => {
                    const request = new AbortController();
                    activeSuggestionRequest = request;

                    try {
                        const suggestionUrl = new URL(suggestionsUrl, window.location.origin);

                        if (search.length > 0) {
                            suggestionUrl.searchParams.set('q', search);
                        }
                        suggestionUrl.searchParams.set('tipo_personal', personnelType);
                        const response = await fetch(suggestionUrl, {
                            headers: { Accept: 'application/json' },
                            signal: request.signal,
                        });
                        const payload = await response.json();

                        if (activeSuggestionRequest !== request || suggestionInput.value.trim() !== search) {
                            return;
                        }

                        if (!response.ok) {
                            showLookupMessage(payload.message || 'No se pudieron consultar las plazas disponibles.', true);
                            closeSuggestions();

                            return;
                        }

                        if (!Array.isArray(payload.data)) {
                            throw new Error('La respuesta de sugerencias no contiene una lista de plazas.');
                        }

                        payload.data.forEach((plaza) => {
                            const button = document.createElement('button');
                            button.type = 'button';
                            button.setAttribute('role', 'option');
                            button.setAttribute('aria-selected', 'false');
                            button.setAttribute(
                                'aria-label',
                                [plaza.clave_presupuestal, plaza.descripcion_plaza, plaza.categoria]
                                    .filter(Boolean)
                                    .join(', '),
                            );
                            button.className = 'flex w-full flex-col items-start rounded-md px-3 py-2 text-left text-sm hover:bg-rose-50 focus:bg-rose-50 focus:outline-none';
                            button.addEventListener('mousedown', (event) => event.preventDefault());
                            button.addEventListener('click', () => selectSuggestion(plaza));

                            const key = document.createElement('span');
                            key.className = 'font-semibold text-gray-900';
                            key.textContent = plaza.clave_presupuestal;
                            button.append(key);

                            const description = [plaza.descripcion_plaza, plaza.categoria]
                                .filter(Boolean)
                                .join(' · ');

                            if (description) {
                                const detail = document.createElement('span');
                                detail.className = 'text-xs text-gray-600';
                                detail.textContent = description;
                                button.append(detail);
                            }

                            suggestionPanel.append(button);
                        });

                        if (payload.data.length === 0) {
                            showNoSuggestions();
                        } else {
                            const exactMatch = payload.data.find(
                                (plaza) => plaza.clave_presupuestal.trim().toUpperCase() === search.toUpperCase(),
                            );

                            if (exactMatch) {
                                loadCatalogValues(suggestionInput);
                            }
                            openSuggestions();
                        }
                    } catch (error) {
                        if (error.name !== 'AbortError' && activeSuggestionRequest === request) {
                            showLookupMessage('No se pudieron consultar las plazas disponibles. Verifica tu conexión e inténtalo de nuevo.', true);
                            closeSuggestions();
                        }
                    }
                }, 200);
            };

            suggestionInput.addEventListener('input', loadSuggestions);
            suggestionInput.addEventListener('focus', loadSuggestions);
            suggestionInput.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closeSuggestions();
                } else if (event.key === 'ArrowDown' && !suggestionPanel.hidden) {
                    const firstButton = suggestionButtons()[0];

                    if (firstButton) {
                        event.preventDefault();
                        firstButton.focus();
                    }
                }
            });
            suggestionInput.addEventListener('blur', closeSuggestionsWhenFocusLeaves);
            suggestionPanel.addEventListener('focusout', closeSuggestionsWhenFocusLeaves);
            suggestionPanel.addEventListener('keydown', (event) => {
                const buttons = suggestionButtons();
                const activeIndex = buttons.indexOf(document.activeElement);

                if (event.key === 'ArrowDown' && activeIndex < buttons.length - 1) {
                    event.preventDefault();
                    buttons[activeIndex + 1].focus();
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();

                    if (activeIndex <= 0) {
                        suggestionInput.focus();
                    } else {
                        buttons[activeIndex - 1].focus();
                    }
                } else if (event.key === 'Escape') {
                    closeSuggestions();
                    suggestionInput.focus();
                }
            });
        });
    }
});

const menuToggle = document.querySelector('[data-navbar-toggle]');
const mobileMenu = document.querySelector('[data-navbar-menu]');

if (menuToggle && mobileMenu) {
    const menuIcon = menuToggle.querySelector('[data-menu-icon]');
    const closeIcon = menuToggle.querySelector('[data-close-icon]');

    const setMenuOpen = (isOpen) => {
        menuToggle.setAttribute('aria-expanded', String(isOpen));
        menuToggle.setAttribute(
            'aria-label',
            isOpen ? 'Cerrar menú de navegación' : 'Abrir menú de navegación',
        );
        mobileMenu.classList.toggle('hidden', !isOpen);
        menuIcon?.classList.toggle('hidden', isOpen);
        closeIcon?.classList.toggle('hidden', !isOpen);
    };

    menuToggle.addEventListener('click', () => {
        setMenuOpen(menuToggle.getAttribute('aria-expanded') !== 'true');
    });

    mobileMenu.addEventListener('click', (event) => {
        if (event.target instanceof HTMLAnchorElement) {
            setMenuOpen(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menuToggle.getAttribute('aria-expanded') === 'true') {
            setMenuOpen(false);
            menuToggle.focus();
        }
    });
}

const profileMenu = document.querySelector('[data-profile-menu]');

if (profileMenu) {
    const profileToggle = profileMenu.querySelector('[data-profile-toggle]');
    const profileDropdown = profileMenu.querySelector('[data-profile-dropdown]');

    if (profileToggle && profileDropdown) {
        const setProfileMenuOpen = (isOpen) => {
            profileToggle.setAttribute('aria-expanded', String(isOpen));
            profileToggle.setAttribute(
                'aria-label',
                isOpen ? 'Cerrar menú del perfil' : 'Abrir menú del perfil',
            );
            profileDropdown.classList.toggle('hidden', !isOpen);
        };

        profileToggle.addEventListener('click', () => {
            setProfileMenuOpen(profileToggle.getAttribute('aria-expanded') !== 'true');
        });

        document.addEventListener('click', (event) => {
            if (event.target instanceof Node && !profileMenu.contains(event.target)) {
                setProfileMenuOpen(false);
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && profileToggle.getAttribute('aria-expanded') === 'true') {
                setProfileMenuOpen(false);
                profileToggle.focus();
            }
        });
    }
}

const notificationsMenu = document.querySelector('[data-notifications-menu]');

if (notificationsMenu) {
    const notificationsToggle = notificationsMenu.querySelector('[data-notifications-toggle]');
    const notificationsDropdown = notificationsMenu.querySelector('[data-notifications-dropdown]');

    if (notificationsToggle && notificationsDropdown) {
        const setNotificationsOpen = (isOpen) => {
            notificationsToggle.setAttribute('aria-expanded', String(isOpen));
            notificationsDropdown.classList.toggle('hidden', !isOpen);
        };

        notificationsToggle.addEventListener('click', () => {
            setNotificationsOpen(notificationsToggle.getAttribute('aria-expanded') !== 'true');
        });

        document.addEventListener('click', (event) => {
            if (event.target instanceof Node && !notificationsMenu.contains(event.target)) {
                setNotificationsOpen(false);
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && notificationsToggle.getAttribute('aria-expanded') === 'true') {
                setNotificationsOpen(false);
                notificationsToggle.focus();
            }
        });
    }
}

const THEME_STORAGE_KEY = 'itm-color-mode';

const syncThemeControls = (theme) => {
    const normalized = theme === 'dark' ? 'dark' : 'light';
    const isDark = normalized === 'dark';

    document.documentElement.dataset.theme = normalized;

    document.querySelectorAll('[data-theme-toggle]').forEach((toggle) => {
        toggle.setAttribute('aria-pressed', String(isDark));

        const themeLabel = toggle.querySelector('[data-theme-label]');
        const themeBadge = toggle.querySelector('[data-theme-badge]');
        const sunIcon = toggle.querySelector('[data-theme-sun]');
        const moonIcon = toggle.querySelector('[data-theme-moon]');

        if (themeLabel) {
            themeLabel.textContent = isDark ? 'Modo claro' : 'Modo oscuro';
        }

        if (themeBadge) {
            themeBadge.textContent = isDark ? 'Activo' : 'Desactivado';
        }

        sunIcon?.classList.toggle('hidden', !isDark);
        moonIcon?.classList.toggle('hidden', isDark);
    });
};

const savedTheme = localStorage.getItem(THEME_STORAGE_KEY);
const initialTheme = savedTheme === 'dark' || savedTheme === 'light'
    ? savedTheme
    : (document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light');

syncThemeControls(initialTheme);

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const toggle = event.target.closest('[data-theme-toggle]');
    if (!toggle) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    localStorage.setItem(THEME_STORAGE_KEY, nextTheme);
    syncThemeControls(nextTheme);
});

document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
    const inputId = toggle.getAttribute('aria-controls');
    const passwordInput = inputId ? document.getElementById(inputId) : null;
    const toggleLabel = toggle.querySelector('[data-password-toggle-label]');
    const passwordLabel = toggle.getAttribute('data-password-label');

    if (
        !(passwordInput instanceof HTMLInputElement)
        || !(toggleLabel instanceof HTMLElement)
        || !passwordLabel
    ) {
        return;
    }

    toggle.addEventListener('click', () => {
        const isVisible = passwordInput.type === 'text';
        passwordInput.type = isVisible ? 'password' : 'text';
        toggleLabel.textContent = isVisible ? 'Mostrar' : 'Ocultar';
        toggle.setAttribute('aria-label', `${isVisible ? 'Mostrar' : 'Ocultar'} ${passwordLabel}`);
        toggle.setAttribute('aria-pressed', String(!isVisible));
    });
});

document.querySelectorAll('[data-account-form]').forEach((accountForm) => {
    const roleSelect = accountForm.querySelector('[data-account-role]');
    const applicantFields = accountForm.querySelector('[data-applicant-fields]');
    const applicantType = accountForm.querySelector('[data-applicant-type]');
    const positionField = accountForm.querySelector('[data-teaching-position-field]');
    const positionSelect = accountForm.querySelector('[name="plaza_jornada"]');
    const nonTeachingKeyField = accountForm.querySelector('[data-non-teaching-budget-key-field]');
    const nonTeachingKeyInput = accountForm.querySelector('[name="clave_presupuestal"]');

    if (applicantType instanceof HTMLSelectElement) {
        const updateAccountFields = () => {
            const isApplicant = !(roleSelect instanceof HTMLSelectElement)
                || roleSelect.value === 'usuario';
            const isTeachingApplicant = isApplicant && applicantType.value === 'aspirante_docente';
            const isNonTeachingApplicant = isApplicant && applicantType.value === 'aspirante_no_docente';

            if (applicantFields instanceof HTMLElement) {
                applicantFields.hidden = !isApplicant;
                applicantFields.querySelectorAll('input, select').forEach((field) => {
                    if (field instanceof HTMLInputElement || field instanceof HTMLSelectElement) {
                        field.disabled = !isApplicant;

                        if (field.hasAttribute('data-required-for-applicant')) {
                            field.required = isApplicant;
                        }
                    }
                });
            }

            if (positionField instanceof HTMLElement && positionSelect instanceof HTMLSelectElement) {
                positionField.hidden = !isTeachingApplicant;
                positionSelect.disabled = !isTeachingApplicant;
                positionSelect.required = isTeachingApplicant;

                if (!isTeachingApplicant) {
                    positionSelect.value = '';
                }
            }

            if (
                nonTeachingKeyField instanceof HTMLElement
                && (nonTeachingKeyInput instanceof HTMLInputElement || nonTeachingKeyInput instanceof HTMLSelectElement)
            ) {
                nonTeachingKeyField.hidden = !isNonTeachingApplicant;
                nonTeachingKeyInput.disabled = !isNonTeachingApplicant;
                nonTeachingKeyInput.required = isNonTeachingApplicant;

                if (!isNonTeachingApplicant) {
                    nonTeachingKeyInput.value = '';
                }
            }
        };

        roleSelect?.addEventListener('change', updateAccountFields);
        applicantType.addEventListener('change', updateAccountFields);
        updateAccountFields();
    }
});

const convocatoriaForm = document.querySelector('[data-convocatoria-form]');

if (convocatoriaForm) {
    const typeControls = convocatoriaForm.querySelectorAll('[data-convocatoria-type]');
    const detailSections = convocatoriaForm.querySelectorAll('[data-convocatoria-details]');
    const openOnlySections = convocatoriaForm.querySelectorAll('[data-open-convocatoria-only]');
    const startDateInput = convocatoriaForm.querySelector('[name="fecha_inicio"]');
    const endDateInput = convocatoriaForm.querySelector('[name="fecha_fin"]');
    const personnelTypeInput = convocatoriaForm.querySelector('[name="tipo_personal"]');
    const closingGuidance = convocatoriaForm.querySelector('[data-convocatoria-closing-guidance]');
    const generalDeadlineLabel = convocatoriaForm.querySelector('[data-global-deadline-label]');
    const generalDeadlineWarning = convocatoriaForm.querySelector('[data-global-deadline-warning]');
    const isAutoClose = convocatoriaForm.hasAttribute('data-auto-close-end');
    let endDateWasEdited = Boolean(endDateInput?.value);

    const toDateInputValue = (date) => [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');

    const addWeekdays = (dateValue, weekdays) => {
        const date = new Date(`${dateValue}T00:00:00`);

        if (Number.isNaN(date.getTime())) {
            return '';
        }

        let remainingWeekdays = weekdays;

        while (remainingWeekdays > 0) {
            date.setDate(date.getDate() + 1);

            if (date.getDay() !== 0 && date.getDay() !== 6) {
                remainingWeekdays -= 1;
            }
        }

        return toDateInputValue(date);
    };

    const addCalendarDays = (dateValue, days) => {
        const date = new Date(`${dateValue}T00:00:00`);

        if (Number.isNaN(date.getTime())) {
            return '';
        }

        date.setDate(date.getDate() + days);

        return toDateInputValue(date);
    };

    const formatDate = (dateValue) => {
        const [year, month, day] = dateValue.split('-').map(Number);

        return new Intl.DateTimeFormat('es-MX', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
        }).format(new Date(year, month - 1, day));
    };

    const updateClosingDateRules = () => {
        if (!startDateInput || !endDateInput) {
            return;
        }

        const startDate = startDateInput.value;
        const personnelType = personnelTypeInput?.value;

        if (!startDate) {
            endDateInput.removeAttribute('min');
            endDateInput.removeAttribute('max');

            return;
        }

        const tenWeekdaysAfterStart = addWeekdays(startDate, 10);
        endDateInput.min = personnelType === 'No docente' ? tenWeekdaysAfterStart : startDate;

        if (personnelType === 'Docente') {
            endDateInput.max = tenWeekdaysAfterStart;
        } else {
            endDateInput.removeAttribute('max');
        }

        if (closingGuidance) {
            closingGuidance.textContent = personnelType === 'Docente'
                ? 'En convocatorias docentes, la fecha de cierre no puede ser posterior a 10 días hábiles desde el inicio.'
                : 'En convocatorias no docentes, la fecha de cierre debe ser al menos 10 días hábiles después del inicio.';
        }

        const publicationDate = convocatoriaForm.dataset.publicationDate || startDate;
        const generalDeadline = personnelType === 'Docente'
            ? addCalendarDays(publicationDate, 60)
            : addWeekdays(publicationDate, 60);

        if (generalDeadlineLabel) {
            const period = personnelType === 'Docente' ? '60 días naturales' : '60 días hábiles';
            generalDeadlineLabel.textContent = `Límite general para todo el proceso: ${formatDate(generalDeadline)} (${period} desde la publicación).`;
        }

        if (generalDeadlineWarning) {
            generalDeadlineWarning.hidden = !endDateInput.value || endDateInput.value <= generalDeadline;
        }
    };

    if (convocatoriaForm.hasAttribute('data-publication-driven-creation')) {
        const publicationDateField = convocatoriaForm.querySelector('[name="fecha_publicacion"]');
        const closingDateSummary = convocatoriaForm.querySelector('[data-automatic-closing-date]');
        const reviewDeadlineSummary = convocatoriaForm.querySelector('[data-automatic-review-deadline]');

        const updateAutomaticSchedule = () => {
            if (
                !(publicationDateField instanceof HTMLInputElement)
                || !publicationDateField.value
                || !startDateInput
                || !endDateInput
            ) {
                return;
            }

            const closingDate = addWeekdays(publicationDateField.value, 10);
            const reviewDeadline = addCalendarDays(publicationDateField.value, 60);
            startDateInput.value = publicationDateField.value;
            endDateInput.value = closingDate;
            convocatoriaForm.dataset.publicationDate = publicationDateField.value;

            if (closingDateSummary) {
                closingDateSummary.textContent = `${formatDate(publicationDateField.value)} al ${formatDate(closingDate)}`;
            }

            if (reviewDeadlineSummary) {
                reviewDeadlineSummary.textContent = formatDate(reviewDeadline);
            }

            updateClosingDateRules();
        };

        publicationDateField?.addEventListener('change', updateAutomaticSchedule);
        updateAutomaticSchedule();
    }

    if (startDateInput && endDateInput) {
        endDateInput.addEventListener('change', () => {
            endDateWasEdited = true;
            updateClosingDateRules();
        });

        startDateInput.addEventListener('change', () => {
            if (isAutoClose && startDateInput.value && !endDateWasEdited) {
                endDateInput.value = addWeekdays(startDateInput.value, 10);
            }

            updateClosingDateRules();
        });
    }

    if (isAutoClose && startDateInput?.value && endDateInput && !endDateWasEdited) {
        endDateInput.value = addWeekdays(startDateInput.value, 10);
    }

    const updateConvocatoriaDetails = () => {
        const tipoPersonal = convocatoriaForm.querySelector('[name="tipo_personal"]')?.value;
        const tipoConcurso = convocatoriaForm.querySelector('[name="tipo_concurso"]')?.value;
        const isOpen = tipoConcurso === 'Abierta';

        detailSections.forEach((section) => {
            const isSelected = section.dataset.tipoPersonal === tipoPersonal
                && (section.dataset.tipoConcurso === '*' || section.dataset.tipoConcurso === tipoConcurso);
            section.hidden = !isSelected;
            section.disabled = !isSelected;
        });

        openOnlySections.forEach((section) => {
            section.hidden = !isOpen;
            section.disabled = !isOpen;
        });
    };

    typeControls.forEach((control) => control.addEventListener('change', () => {
        if (isAutoClose && endDateInput && !endDateWasEdited && startDateInput?.value) {
            endDateInput.value = addWeekdays(startDateInput.value, 10);
        }

        updateConvocatoriaDetails();
        updateClosingDateRules();
    }));
    updateConvocatoriaDetails();
    updateClosingDateRules();
}

const deleteModal = document.querySelector('[data-delete-modal]');

if (deleteModal) {
    const deleteModalPanel = deleteModal.querySelector('[data-delete-modal-panel]');
    const deleteModalMessage = deleteModal.querySelector('[data-delete-modal-message]');
    const deleteModalCancel = deleteModal.querySelector('[data-delete-cancel]');
    const deleteModalConfirm = deleteModal.querySelector('[data-delete-confirm]');
    let deleteForm = null;
    let deletePreviousFocus = null;

    const setDeleteModalOpen = (isOpen) => {
        deleteModal.classList.toggle('hidden', !isOpen);
        deleteModal.classList.toggle('flex', isOpen);
        deleteModal.setAttribute('aria-hidden', String(!isOpen));
        document.body.classList.toggle('overflow-hidden', isOpen);

        if (isOpen) {
            deletePreviousFocus = document.activeElement;
            deleteModalCancel?.focus();
        } else {
            deletePreviousFocus?.focus();
        }
    };

    document.querySelectorAll('[data-delete-open]').forEach((button) => {
        button.addEventListener('click', () => {
            deleteForm = button.closest('[data-delete-form]');

            if (!deleteForm) {
                return;
            }

            const applicantCount = Number(deleteForm.dataset.postulantesCount ?? 0);
            const title = deleteForm.dataset.convocatoriaTitle ?? 'esta convocatoria';
            deleteModalMessage.textContent = applicantCount > 0
                ? `Esta convocatoria tiene ${applicantCount} postulante(s). ¿Está seguro de eliminar "${title}" y todos sus expedientes?`
                : `¿Está seguro de eliminar "${title}"?`;
            setDeleteModalOpen(true);
        });
    });

    deleteModalCancel?.addEventListener('click', () => setDeleteModalOpen(false));
    deleteModalConfirm?.addEventListener('click', () => {
        if (deleteForm) {
            deleteForm.submit();
        }
    });
    deleteModal.addEventListener('click', (event) => {
        if (event.target === deleteModal) {
            setDeleteModalOpen(false);
        }
    });
    deleteModalPanel?.addEventListener('click', (event) => event.stopPropagation());

    document.addEventListener('keydown', (event) => {
        if (deleteModal.getAttribute('aria-hidden') !== 'false') {
            return;
        }

        if (event.key === 'Escape') {
            setDeleteModalOpen(false);
            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const focusableElements = deleteModal.querySelectorAll(
            'button:not([disabled]), [href], [tabindex]:not([tabindex="-1"])',
        );
        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];

        if (event.shiftKey && document.activeElement === firstElement) {
            event.preventDefault();
            lastElement?.focus();
        } else if (!event.shiftKey && document.activeElement === lastElement) {
            event.preventDefault();
            firstElement?.focus();
        }
    });
}

const returnModal = document.querySelector('[data-return-modal]');

if (returnModal) {
    const returnModalPanel = returnModal.querySelector('[data-return-modal-panel]');
    const returnModalMessage = returnModal.querySelector('[data-return-modal-message]');
    const returnModalCancel = returnModal.querySelector('[data-return-cancel]');
    const returnModalConfirm = returnModal.querySelector('[data-return-confirm]');
    let returnForm = null;
    let returnPreviousFocus = null;

    const setReturnModalOpen = (isOpen) => {
        returnModal.classList.toggle('hidden', !isOpen);
        returnModal.classList.toggle('flex', isOpen);
        returnModal.setAttribute('aria-hidden', String(!isOpen));
        document.body.classList.toggle('overflow-hidden', isOpen);

        if (isOpen) {
            returnPreviousFocus = document.activeElement;
            returnModalCancel?.focus();
        } else {
            returnPreviousFocus?.focus();
        }
    };

    document.querySelectorAll('[data-return-open]').forEach((button) => {
        button.addEventListener('click', () => {
            returnForm = button.closest('[data-return-form]');

            if (!returnForm) {
                return;
            }

            const applicant = returnForm.dataset.returnUser ?? 'el usuario';
            const convocatoria = returnForm.dataset.returnConvocatoria ?? 'esta convocatoria';
            returnModalMessage.textContent = `¿Devolver el expediente de ${applicant} para la convocatoria "${convocatoria}"? El usuario recibirá una notificación y podrá corregirlo.`;
            setReturnModalOpen(true);
        });
    });

    returnModalCancel?.addEventListener('click', () => setReturnModalOpen(false));
    returnModalConfirm?.addEventListener('click', () => {
        if (returnForm) {
            returnForm.submit();
        }
    });
    returnModal.addEventListener('click', (event) => {
        if (event.target === returnModal) {
            setReturnModalOpen(false);
        }
    });
    returnModalPanel?.addEventListener('click', (event) => event.stopPropagation());

    document.addEventListener('keydown', (event) => {
        if (returnModal.getAttribute('aria-hidden') !== 'false') {
            return;
        }

        if (event.key === 'Escape') {
            setReturnModalOpen(false);
            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const focusableElements = returnModal.querySelectorAll(
            'button:not([disabled]), [href], [tabindex]:not([tabindex="-1"])',
        );
        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];

        if (event.shiftKey && document.activeElement === firstElement) {
            event.preventDefault();
            lastElement?.focus();
        } else if (!event.shiftKey && document.activeElement === lastElement) {
            event.preventDefault();
            firstElement?.focus();
        }
    });
}

const photoModal = document.querySelector('[data-photo-modal]');

if (photoModal) {
    const photoModalOpen = document.querySelector('[data-photo-modal-open]');
    const photoModalClose = photoModal.querySelector('[data-photo-modal-close]');
    const photoModalPanel = photoModal.querySelector('[data-photo-modal-panel]');
    const photoCurrent = photoModal.querySelector('[data-photo-current]');
    const photoEmpty = photoModal.querySelector('[data-photo-empty]');
    const photoEditor = photoModal.querySelector('[data-photo-editor]');
    const photoChooseButtons = photoModal.querySelectorAll('[data-photo-choose]');
    const photoInput = photoModal.querySelector('[data-photo-input]');
    const photoStage = photoModal.querySelector('[data-photo-crop-stage]');
    const photoPreviewCanvas = photoModal.querySelector('[data-photo-crop-preview]');
    const photoZoom = photoModal.querySelector('[data-photo-zoom]');
    const photoUploadForm = photoModal.querySelector('[data-photo-upload-form]');
    const photoSubmit = photoModal.querySelector('[data-photo-submit]');
    const photoCancelSelection = photoModal.querySelector('[data-photo-cancel-selection]');
    let photoObjectUrl = null;
    let photoSourceImage = null;
    let photoScale = 1;
    let photoOffsetX = 0;
    let photoOffsetY = 0;
    let photoBaseScale = 1;
    let photoImageWidth = 0;
    let photoImageHeight = 0;
    let photoDragging = false;
    let photoDragOrigin = null;
    let photoPreviousFocus = null;

    const setModalOpen = (isOpen) => {
        photoModal.classList.toggle('hidden', !isOpen);
        photoModal.classList.toggle('flex', isOpen);
        photoModal.setAttribute('aria-hidden', String(!isOpen));
        document.body.classList.toggle('overflow-hidden', isOpen);

        if (isOpen) {
            photoPreviousFocus = document.activeElement;
            photoModalClose?.focus();
        } else {
            photoPreviousFocus?.focus();
        }
    };

    const setCropImagePosition = () => {
        if (!photoPreviewCanvas || !photoStage || !photoSourceImage || !photoImageWidth || !photoImageHeight) {
            return;
        }

        photoScale = Number(photoZoom?.value ?? 1);
        const stageSize = photoStage.clientWidth;
        const scaledWidth = photoImageWidth * photoBaseScale * photoScale;
        const scaledHeight = photoImageHeight * photoBaseScale * photoScale;
        const maxOffsetX = Math.max(0, (scaledWidth - stageSize) / 2);
        const maxOffsetY = Math.max(0, (scaledHeight - stageSize) / 2);
        photoOffsetX = Math.max(-maxOffsetX, Math.min(maxOffsetX, photoOffsetX));
        photoOffsetY = Math.max(-maxOffsetY, Math.min(maxOffsetY, photoOffsetY));
        photoDrawCrop(photoPreviewCanvas, photoPreviewCanvas.width);
    };

    const photoGetCrop = () => {
        const sourceSize = Math.min(photoImageWidth, photoImageHeight) / photoScale;
        const sourceScale = photoBaseScale * photoScale;

        return {
            x: (photoImageWidth - sourceSize) / 2 - photoOffsetX / sourceScale,
            y: (photoImageHeight - sourceSize) / 2 - photoOffsetY / sourceScale,
            size: sourceSize,
        };
    };

    const photoDrawCrop = (canvas, outputSize) => {
        const context = canvas.getContext('2d');

        if (!context || !photoSourceImage) {
            throw new Error('No se pudo preparar la vista previa de la foto.');
        }

        const crop = photoGetCrop();
        canvas.width = outputSize;
        canvas.height = outputSize;
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, outputSize, outputSize);
        context.imageSmoothingEnabled = true;
        context.imageSmoothingQuality = 'high';
        context.drawImage(
            photoSourceImage,
            crop.x,
            crop.y,
            crop.size,
            crop.size,
            0,
            0,
            outputSize,
            outputSize,
        );
    };

    const showCurrentPhoto = () => {
        photoEditor?.classList.add('hidden');
        photoCurrent?.classList.remove('hidden');
        photoEmpty?.classList.remove('hidden');
        photoSubmit.disabled = true;
        photoSourceImage = null;
        photoImageWidth = 0;
        photoImageHeight = 0;
        if (photoObjectUrl) {
            URL.revokeObjectURL(photoObjectUrl);
            photoObjectUrl = null;
        }
        if (photoInput) {
            photoInput.value = '';
        }
    };

    const choosePhoto = () => {
        showCurrentPhoto();
        if (photoInput) {
            photoInput.value = '';
            photoInput.click();
        }
    };

    photoModalOpen?.addEventListener('click', () => setModalOpen(true));
    photoModalClose?.addEventListener('click', () => setModalOpen(false));
    photoModal.addEventListener('click', (event) => {
        if (event.target === photoModal) {
            setModalOpen(false);
        }
    });
    photoModalPanel?.addEventListener('click', (event) => event.stopPropagation());
    photoChooseButtons.forEach((button) => button.addEventListener('click', choosePhoto));
    photoCancelSelection?.addEventListener('click', showCurrentPhoto);
    photoZoom?.addEventListener('input', setCropImagePosition);

    photoInput?.addEventListener('change', () => {
        const file = photoInput.files?.[0];

        if (!file) {
            return;
        }

        if (photoObjectUrl) {
            URL.revokeObjectURL(photoObjectUrl);
        }

        photoObjectUrl = URL.createObjectURL(file);
        photoSourceImage = new Image();
        photoSourceImage.onload = () => {
            photoImageWidth = photoSourceImage.naturalWidth;
            photoImageHeight = photoSourceImage.naturalHeight;

            if (!photoImageWidth || !photoImageHeight || photoImageWidth > 12000 || photoImageHeight > 12000) {
                showCurrentPhoto();
                window.alert('La imagen no se puede procesar. Elige una imagen válida de hasta 12000 × 12000 px.');
                return;
            }

            photoOffsetX = 0;
            photoOffsetY = 0;
            photoZoom.value = '1';
            photoCurrent?.classList.add('hidden');
            photoEmpty?.classList.add('hidden');
            photoEditor?.classList.remove('hidden');
            const stageSize = photoStage.clientWidth;

            if (!stageSize) {
                showCurrentPhoto();
                window.alert('No se pudo preparar el área de recorte. Cierra la ventana e inténtalo de nuevo.');
                return;
            }

            photoBaseScale = stageSize / Math.min(photoImageWidth, photoImageHeight);
            photoSubmit.disabled = false;

            try {
                setCropImagePosition();
            } catch (error) {
                showCurrentPhoto();
                window.alert(error instanceof Error ? error.message : 'No se pudo mostrar la imagen seleccionada.');
            }
        };
        photoSourceImage.onerror = () => {
            showCurrentPhoto();
            window.alert('No se pudo abrir la imagen seleccionada. Prueba con otro archivo JPG, PNG o WebP.');
        };
        photoSourceImage.src = photoObjectUrl;
    });

    photoStage?.addEventListener('pointerdown', (event) => {
        if (photoEditor.classList.contains('hidden')) {
            return;
        }

        photoDragging = true;
        photoDragOrigin = {
            x: event.clientX,
            y: event.clientY,
            offsetX: photoOffsetX,
            offsetY: photoOffsetY,
        };
        photoStage.setPointerCapture(event.pointerId);
    });

    photoStage?.addEventListener('pointermove', (event) => {
        if (!photoDragging || !photoDragOrigin) {
            return;
        }

        photoOffsetX = photoDragOrigin.offsetX + event.clientX - photoDragOrigin.x;
        photoOffsetY = photoDragOrigin.offsetY + event.clientY - photoDragOrigin.y;
        setCropImagePosition();
    });

    photoStage?.addEventListener('pointerup', () => {
        photoDragging = false;
        photoDragOrigin = null;
    });
    photoStage?.addEventListener('pointercancel', () => {
        photoDragging = false;
        photoDragOrigin = null;
    });

    photoUploadForm?.addEventListener('submit', (event) => {
        if (!photoInput?.files?.[0] || !photoSourceImage || !photoImageWidth || !photoImageHeight) {
            event.preventDefault();
            return;
        }

        event.preventDefault();
        photoSubmit.disabled = true;
        try {
            const canvas = document.createElement('canvas');
            photoDrawCrop(canvas, 512);
            canvas.toBlob((blob) => {
                if (!blob || blob.size === 0) {
                    photoSubmit.disabled = false;
                    window.alert('No se pudo generar la foto recortada. Inténtalo de nuevo.');
                    return;
                }

                try {
                    const croppedPhoto = new File([blob], 'foto-perfil.jpg', { type: 'image/jpeg' });
                    const transfer = new DataTransfer();
                    transfer.items.add(croppedPhoto);
                    photoInput.files = transfer.files;
                    photoUploadForm.submit();
                } catch (error) {
                    photoSubmit.disabled = false;
                    window.alert(error instanceof Error ? error.message : 'No se pudo preparar la foto para subirla.');
                }
            }, 'image/jpeg', 0.9);
        } catch (error) {
            photoSubmit.disabled = false;
            window.alert(error instanceof Error ? error.message : 'No se pudo recortar la foto seleccionada.');
        }
    });

    document.addEventListener('keydown', (event) => {
        if (photoModal.getAttribute('aria-hidden') !== 'false') {
            return;
        }

        if (event.key === 'Escape') {
            setModalOpen(false);
            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const focusableElements = photoModal.querySelectorAll(
            'button:not([disabled]), input:not([disabled]), [href], [tabindex]:not([tabindex="-1"])',
        );
        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];

        if (event.shiftKey && document.activeElement === firstElement) {
            event.preventDefault();
            lastElement?.focus();
        } else if (!event.shiftKey && document.activeElement === lastElement) {
            event.preventDefault();
            firstElement?.focus();
        }
    });

    if (photoModal.hasAttribute('data-photo-modal-autopen')) {
        setModalOpen(true);
        photoEditor?.classList.remove('hidden');
        photoCurrent?.classList.add('hidden');
        photoEmpty?.classList.add('hidden');
    }
}

document.querySelectorAll('[data-pdf-viewer]').forEach((pdfViewer) => {
    const pdfFrame = pdfViewer.querySelector('[data-pdf-frame]');
    const previewPanel = pdfViewer.querySelector('[data-pdf-preview]');
    const placeholder = pdfViewer.querySelector('[data-pdf-placeholder]');
    const pdfTitle = pdfViewer.querySelector('[data-pdf-current-title]');
    const openPdfLink = pdfViewer.querySelector('[data-pdf-open-new-tab]');
    const pdfStatus = pdfViewer.querySelector('[data-pdf-viewer-status]');

    const setPdfStatus = (message) => {
        if (!(pdfStatus instanceof HTMLElement)) {
            return;
        }

        pdfStatus.textContent = message;
        pdfStatus.classList.toggle('hidden', message === '');
    };

    const setToggleButtonState = (button, isExpanded) => {
        button.setAttribute('aria-expanded', String(isExpanded));
        button.setAttribute(
            'aria-label',
            `${isExpanded ? 'Ocultar' : 'Mostrar'} PDF: ${button.dataset.pdfTitle ?? 'documento'}`,
        );
        button.classList.toggle('border-rose-300', isExpanded);
        button.classList.toggle('bg-rose-50', isExpanded);
        button.classList.toggle('text-rose-900', isExpanded);
        button.classList.toggle('border-gray-200', !isExpanded);
        button.classList.toggle('bg-white', !isExpanded);
        button.classList.toggle('text-gray-700', !isExpanded);

        const label = button.querySelector('[data-pdf-toggle-label]');
        const chevron = button.querySelector('[data-pdf-toggle-chevron]');

        if (label instanceof HTMLElement) {
            label.textContent = isExpanded ? 'Ocultar' : 'Ver PDF';
        }

        chevron?.classList.toggle('rotate-180', isExpanded);
    };

    const hidePdf = () => {
        if (pdfFrame instanceof HTMLIFrameElement) {
            pdfFrame.removeAttribute('src');
        }

        previewPanel?.classList.add('hidden');
        placeholder?.classList.remove('hidden');

        pdfViewer.querySelectorAll('[data-pdf-viewer-toggle]').forEach((button) => {
            if (button instanceof HTMLButtonElement) {
                setToggleButtonState(button, false);
            }
        });

        if (openPdfLink instanceof HTMLAnchorElement) {
            openPdfLink.href = '#';
        }

        if (pdfTitle instanceof HTMLElement) {
            pdfTitle.textContent = '';
        }

        setPdfStatus('');
    };

    pdfViewer.addEventListener('click', async (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const toggleButton = event.target.closest('[data-pdf-viewer-toggle]');

        if (toggleButton instanceof HTMLButtonElement) {
            const pdfUrl = toggleButton.dataset.pdfUrl;
            const title = toggleButton.dataset.pdfTitle;
            const controlledPanel = toggleButton.getAttribute('aria-controls');

            if (
                !(pdfFrame instanceof HTMLIFrameElement)
                || !(previewPanel instanceof HTMLElement)
                || !(placeholder instanceof HTMLElement)
                || !(openPdfLink instanceof HTMLAnchorElement)
                || !(pdfTitle instanceof HTMLElement)
                || !pdfUrl
                || !title
                || controlledPanel !== previewPanel.id
            ) {
                setPdfStatus('No se pudo cargar el documento seleccionado.');
                return;
            }

            if (toggleButton.getAttribute('aria-expanded') === 'true') {
                hidePdf();

                return;
            }

            pdfFrame.src = pdfUrl;
            pdfFrame.title = `PDF: ${title}`;
            openPdfLink.href = pdfUrl;
            pdfTitle.textContent = title;
            previewPanel.classList.remove('hidden');
            placeholder.classList.add('hidden');

            pdfViewer.querySelectorAll('[data-pdf-viewer-toggle]').forEach((button) => {
                if (!(button instanceof HTMLButtonElement)) {
                    return;
                }

                setToggleButtonState(button, button === toggleButton);
            });

            setPdfStatus('');

            return;
        }

        if (event.target.closest('[data-pdf-hide]')) {
            hidePdf();

            return;
        }

        const fullscreenButton = event.target.closest('[data-pdf-fullscreen]');

        if (!(fullscreenButton instanceof HTMLButtonElement)) {
            return;
        }

        const fullscreenFrameId = fullscreenButton.dataset.pdfFullscreen;
        const fullscreenFrame = fullscreenFrameId
            ? document.getElementById(fullscreenFrameId)
            : null;

        if (!(fullscreenFrame instanceof HTMLIFrameElement) || fullscreenFrame !== pdfFrame) {
            setPdfStatus('No se encontró el visor para abrirlo en pantalla completa.');

            return;
        }

        if (typeof fullscreenFrame.requestFullscreen !== 'function') {
            setPdfStatus('Este navegador no permite mostrar el documento en pantalla completa.');

            return;
        }

        try {
            await fullscreenFrame.requestFullscreen();
            setPdfStatus('');
        } catch {
            setPdfStatus('El navegador no permitió abrir el documento en pantalla completa.');
        }
    });
});

document.querySelectorAll('[data-application-carousel]').forEach((carousel) => {
    const slides = Array.from(carousel.querySelectorAll('[data-application-slide]'));
    const previousButton = carousel.querySelector('[data-application-previous]');
    const nextButton = carousel.querySelector('[data-application-next]');
    const counter = carousel.querySelector('[data-application-counter]');

    if (
        slides.length < 2
        || !(previousButton instanceof HTMLButtonElement)
        || !(nextButton instanceof HTMLButtonElement)
    ) {
        return;
    }

    let activeIndex = Math.max(0, slides.findIndex((slide) => !slide.hidden));

    const showSlide = (index) => {
        activeIndex = (index + slides.length) % slides.length;

        slides.forEach((slide, slideIndex) => {
            const isActive = slideIndex === activeIndex;
            slide.hidden = !isActive;
            slide.setAttribute('aria-hidden', String(!isActive));
        });

        if (counter) {
            counter.textContent = `Convocatoria ${activeIndex + 1} de ${slides.length}`;
        }
    };

    previousButton.addEventListener('click', () => showSlide(activeIndex - 1));
    nextButton.addEventListener('click', () => showSlide(activeIndex + 1));
});

const formValidationErrors = new WeakMap();
let formValidationErrorId = 0;
let firstInvalidFieldFocusScheduled = false;

const getFormValidationMessage = (field) => {
    const { validity } = field;

    if (validity.valueMissing) {
        return 'Este campo es obligatorio.';
    }

    if (validity.typeMismatch && field instanceof HTMLInputElement && field.type === 'email') {
        return 'Ingresa un correo electrónico válido.';
    }

    if (validity.tooShort) {
        return `Ingresa al menos ${field.minLength} caracteres.`;
    }

    if (validity.tooLong) {
        return `Usa máximo ${field.maxLength} caracteres.`;
    }

    if (validity.patternMismatch) {
        return 'Revisa el formato solicitado.';
    }

    if (validity.rangeUnderflow) {
        return `El valor mínimo permitido es ${field.min}.`;
    }

    if (validity.rangeOverflow) {
        return `El valor máximo permitido es ${field.max}.`;
    }

    return 'Ingresa un valor válido.';
};

const clearFormValidationError = (field) => {
    const validationError = formValidationErrors.get(field);

    if (!validationError) {
        return;
    }

    validationError.element.remove();
    field.removeAttribute('aria-invalid');

    const describedBy = (field.getAttribute('aria-describedby') ?? '')
        .split(/\s+/)
        .filter((id) => id && id !== validationError.element.id);

    if (describedBy.length > 0) {
        field.setAttribute('aria-describedby', describedBy.join(' '));
    } else {
        field.removeAttribute('aria-describedby');
    }

    formValidationErrors.delete(field);
};

const updateFormValidationError = (field) => {
    const validationError = formValidationErrors.get(field);

    if (!validationError) {
        return;
    }

    if (field.validity.valid) {
        clearFormValidationError(field);

        return;
    }

    validationError.message.textContent = getFormValidationMessage(field);
};

document.addEventListener('invalid', (event) => {
    const field = event.target;

    if (
        !(field instanceof HTMLInputElement)
        && !(field instanceof HTMLSelectElement)
        && !(field instanceof HTMLTextAreaElement)
    ) {
        return;
    }

    event.preventDefault();

    if (!firstInvalidFieldFocusScheduled) {
        firstInvalidFieldFocusScheduled = true;
        field.focus();
        requestAnimationFrame(() => {
            firstInvalidFieldFocusScheduled = false;
        });
    }

    let validationError = formValidationErrors.get(field);

    if (!validationError) {
        const element = document.createElement('p');
        const indicator = document.createElement('span');
        const message = document.createElement('span');
        let id = '';

        do {
            formValidationErrorId += 1;
            id = `form-validation-error-${formValidationErrorId}`;
        } while (document.getElementById(id));

        element.id = id;
        element.className = 'mt-1.5 flex items-center gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm font-medium text-red-700';
        indicator.className = 'flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-red-100 text-xs font-bold text-red-800';
        indicator.setAttribute('aria-hidden', 'true');
        indicator.textContent = '!';
        element.append(indicator, message);

        const fieldContainer = field.parentElement?.classList.contains('relative')
            ? field.parentElement
            : field;
        fieldContainer.insertAdjacentElement('afterend', element);

        const describedBy = (field.getAttribute('aria-describedby') ?? '')
            .split(/\s+/)
            .filter(Boolean);

        field.setAttribute('aria-describedby', [...describedBy, id].join(' '));
        field.setAttribute('aria-invalid', 'true');

        validationError = { element, message };
        formValidationErrors.set(field, validationError);
    }

    updateFormValidationError(field);
}, true);

document.addEventListener('input', (event) => {
    if (event.target instanceof HTMLElement) {
        updateFormValidationError(event.target);
    }
}, true);

document.addEventListener('change', (event) => {
    if (event.target instanceof HTMLElement) {
        updateFormValidationError(event.target);
    }
}, true);