import './calendario.js';

document.querySelectorAll('[data-convocatoria-form]').forEach((form) => {
    const lookupTemplate = form.dataset.plazaLookupUrl;
    const suggestionsUrl = form.dataset.plazaSuggestionsUrl;
    const diagonalLookupTemplate = form.dataset.diagonalLookupUrl;
    const diagonalSuggestionsUrl = form.dataset.diagonalSuggestionsUrl;

    if (!lookupTemplate && !diagonalLookupTemplate) {
        return;
    }

    const message = form.querySelector('[data-plaza-lookup-message]');
    const showLookupMessage = (text, isError = false) => {
        if (!message) {
            return;
        }

        message.textContent = text;
        message.hidden = text === '';
        message.classList.toggle('text-red-700', isError);
        message.classList.toggle('text-emerald-700', !isError);
    };
    const confirmEmployeeOccupancy = (data) => new Promise((resolve) => {
        const dialog = form.querySelector('[data-employee-plaza-dialog]');
        const dialogMessage = dialog?.querySelector('[data-employee-plaza-message]');
        const cancelButton = dialog?.querySelector('[data-employee-plaza-cancel]');
        const confirmButton = dialog?.querySelector('[data-employee-plaza-confirm]');

        if (
            !(dialog instanceof HTMLDialogElement)
            || !(dialogMessage instanceof HTMLElement)
            || !(cancelButton instanceof HTMLButtonElement)
            || !(confirmButton instanceof HTMLButtonElement)
        ) {
            showLookupMessage('No se pudo abrir la confirmación de los datos de la plaza.', true);
            resolve(null);

            return;
        }

        const budgetKey = data.clave_presupuestal || 'sin clave presupuestal registrada';
        const diagonal = data.diagonal || 'sin diagonal registrada';
        const employeeName = typeof data.nombre === 'string' && data.nombre.trim() !== ''
            ? data.nombre.trim()
            : 'persona registrada';
        dialogMessage.textContent = `La clave presupuestal ${budgetKey} con diagonal ${diagonal} está siendo ocupada por: ${employeeName}.`;

        const finish = (accepted) => {
            cancelButton.removeEventListener('click', cancel);
            confirmButton.removeEventListener('click', accept);
            dialog.removeEventListener('cancel', cancelWithKeyboard);

            if (dialog.open) {
                dialog.close();
            }

            resolve(accepted);
        };
        const cancel = () => finish(false);
        const accept = () => finish(true);
        const cancelWithKeyboard = (event) => {
            event.preventDefault();
            finish(false);
        };

        cancelButton.addEventListener('click', cancel);
        confirmButton.addEventListener('click', accept);
        dialog.addEventListener('cancel', cancelWithKeyboard);
        dialog.showModal();
        cancelButton.focus();
    });
    const formatTeachingJornada = (hours) => {
        const value = String(hours ?? '').trim();
        const match = value.match(/^(\d+(?:[.,]\d+)?)\s*(?:horas?|hrs?)?$/iu);

        if (!match) {
            return value;
        }

        const numericHours = Number(match[1].replace(',', '.'));

        if (numericHours >= 20) {
            return '00.0';
        }

        const formattedHours = numericHours.toFixed(1);

        return numericHours < 10 ? `0${formattedHours}` : formattedHours;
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
            diagonal: 'diagonal',
            ur: 'ur',
            descripcion_plaza: 'descripcion_plaza',
            horas: 'horas',
            jornada: 'jornada',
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
            generales: 'generales',
            alternativa1: 'alternativa1',
            alternativa2: 'alternativa2',
            salario: 'salario',
            despensa_mensual: 'despensa_mensual',
        };

        Object.entries(fieldNames).forEach(([catalogField, detailField]) => {
            const value = catalogField === 'jornada'
                ? formatTeachingJornada(data.horas)
                : catalogField === 'jornada_horario'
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

        [
            ['1', data.alternativa1],
            ['2', data.alternativa2],
        ].forEach(([number, value]) => {
            const checkbox = fieldset.querySelector(`[data-alternative-checkbox="${number}"]`);
            const alternativeInput = fieldset.querySelector(`[data-alternative-value="${number}"]`);
            const alternativeValue = typeof value === 'string' ? value.trim() : '';
            const isAvailable = alternativeValue !== '';
            const hasNoCatalogAlternatives = fieldset.dataset.tipoPersonal === 'No docente'
                && String(data.tipo_alternativa ?? '') === '0'
                && [data.alternativa1, data.alternativa2].every(
                    (alternative) => typeof alternative !== 'string' || alternative.trim() === '',
                );
            const unavailableValue = fieldset.dataset.tipoPersonal === 'No docente' ? '' : 'No aplica.';

            if (checkbox instanceof HTMLInputElement && alternativeInput instanceof HTMLTextAreaElement) {
                checkbox.disabled = !isAvailable && !hasNoCatalogAlternatives;
                checkbox.checked = isAvailable;
                alternativeInput.value = isAvailable ? alternativeValue : unavailableValue;
                alternativeInput.required = isAvailable;
            }
        });

        const previewFields = {
            categoria: data.categoria,
            ur: data.ur,
            descripcion_plaza: data.descripcion_plaza,
            horas: data.horas,
            jornada: formatTeachingJornada(data.horas),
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
            generales: data.generales,
        };

        Object.entries(previewFields).forEach(([field, value]) => {
            const preview = fieldset.querySelector(`[data-catalog-preview="${field}"]`);

            if (preview instanceof HTMLInputElement || preview instanceof HTMLTextAreaElement || preview instanceof HTMLSelectElement) {
                preview.value = value || (field === 'ur' || field === 'jornada' ? '' : 'Por definir');
            } else if (preview) {
                preview.textContent = value || 'Por definir';
            }
        });
    };

    const clearCatalogData = (fieldset) => {
        [
            'categoria_nivel',
            'categoria_aspirada',
            'categoria_vacante',
            'ur',
            'descripcion_plaza',
            'grupo_puesto',
            'horas',
            'jornada',
            'jornada_dias',
            'horario_laboral',
            'jornada_horario',
            'area_conocimiento',
            'area_materia',
            'asignaturas',
            'adscripcion',
            'departamento_adscripcion',
            'perfil_academico',
            'requisitos_reglamentarios',
            'periodo_contratacion',
            'escolaridad_minima',
            'competencias',
            'requisitos_ingreso',
            'generales',
            'alternativa1',
            'alternativa2',
            'salario',
            'despensa_mensual',
        ].forEach((field) => {
            fieldset.querySelectorAll(`[name="detalles[${field}]"]`).forEach((target) => {
                if (
                    target instanceof HTMLInputElement
                    || target instanceof HTMLTextAreaElement
                    || target instanceof HTMLSelectElement
                ) {
                    target.value = '';
                }
            });
        });

        fieldset.querySelectorAll('[data-plaza-assignment]').forEach((target) => {
            if (target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement) {
                target.value = '';
            }
        });
        fieldset.querySelectorAll('[data-catalog-preview]').forEach((preview) => {
            if (
                preview instanceof HTMLInputElement
                || preview instanceof HTMLTextAreaElement
                || preview instanceof HTMLSelectElement
            ) {
                preview.value = '';
            } else {
                preview.textContent = '';
            }
        });
        fieldset.querySelectorAll('[data-alternative-checkbox]').forEach((target) => {
            if (target instanceof HTMLInputElement) {
                target.checked = false;
                target.disabled = false;
            }
        });
        fieldset.querySelectorAll('[data-alternative-value]').forEach((target) => {
            if (target instanceof HTMLTextAreaElement) {
                target.value = '';
                target.required = false;
            }
        });
    };

    form.querySelectorAll('[data-alternative-checkbox]').forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            const alternativeNumber = checkbox.getAttribute('data-alternative-checkbox');
            const alternativeInput = form.querySelector(`[data-alternative-value="${alternativeNumber}"]`);

            if (alternativeInput instanceof HTMLTextAreaElement) {
                alternativeInput.required = checkbox.checked;
            }
        });
    });

    const catalogLookupKeys = new WeakMap();
    const clearCatalogSelectionData = (input) => {
        const fieldset = input.closest('fieldset[data-convocatoria-details]');

        if (!fieldset) {
            return;
        }

        const otherSelector = fieldset.querySelector(
            input.hasAttribute('data-plaza-catalog-key')
                ? '[data-plaza-catalog-diagonal]'
                : '[data-plaza-catalog-key]',
        );

        if (otherSelector instanceof HTMLInputElement) {
            otherSelector.value = '';
            catalogLookupKeys.delete(otherSelector);
        }

        catalogLookupKeys.delete(input);
        clearCatalogData(fieldset);
        showLookupMessage(
            input.value.trim() === ''
                ? 'Se eliminó la selección de plaza y se limpiaron sus datos asociados.'
                : '',
        );
    };

    form.querySelectorAll('[data-plaza-catalog-key], [data-plaza-catalog-diagonal]').forEach((input) => {
        if (input instanceof HTMLInputElement) {
            input.addEventListener('input', () => clearCatalogSelectionData(input));
        }
    });

    const loadCatalogValues = async (input, lookupType = 'key', confirmEmployeeData = true) => {
        const searchValue = input.value.trim();
        const fieldset = input.closest('fieldset[data-convocatoria-details]');
        const template = lookupType === 'diagonal' ? diagonalLookupTemplate : lookupTemplate;

        if (!searchValue || !fieldset || !template) {
            return;
        }

        if (catalogLookupKeys.get(input) === searchValue) {
            return;
        }
        catalogLookupKeys.set(input, searchValue);

        try {
            const lookupUrl = new URL(
                template.replace(
                    lookupType === 'diagonal' ? '__diagonal__' : '__clave__',
                    encodeURIComponent(searchValue),
                ),
                window.location.origin,
            );
            lookupUrl.searchParams.set('tipo_personal', fieldset.dataset.tipoPersonal || 'Docente');
            const response = await fetch(lookupUrl, {
                headers: { Accept: 'application/json' },
            });
            const payload = await response.json();

            if (input.value.trim() !== searchValue) {
                if (catalogLookupKeys.get(input) === searchValue) {
                    catalogLookupKeys.delete(input);
                }

                return;
            }

            if (!response.ok) {
                catalogLookupKeys.delete(input);
                showLookupMessage(
                    payload.message
                        || (lookupType === 'diagonal'
                            ? 'No se encontró la diagonal en el catálogo vigente.'
                            : 'No se encontró la clave en el catálogo vigente.'),
                    true,
                );

                return;
            }

            if (confirmEmployeeData && payload.data.has_employee_data === true) {
                const accepted = await confirmEmployeeOccupancy(payload.data);

                if (input.value.trim() !== searchValue || catalogLookupKeys.get(input) !== searchValue) {
                    return;
                }

                if (accepted === null) {
                    catalogLookupKeys.delete(input);

                    return;
                }

                if (!accepted) {
                    fieldset.querySelectorAll('[data-plaza-catalog-key], [data-plaza-catalog-diagonal]').forEach((selector) => {
                        if (selector instanceof HTMLInputElement) {
                            selector.value = '';
                            catalogLookupKeys.delete(selector);
                        }
                    });
                    clearCatalogData(fieldset);
                    showLookupMessage('Selección cancelada. No se cargaron los datos de la plaza.');
                    input.focus();

                    return;
                }
            }

            copyCatalogData(fieldset, payload.data);

            showLookupMessage('Se cargaron los datos de plaza y salario; los datos personales no se copiaron.');
        } catch {
            if (catalogLookupKeys.get(input) === searchValue) {
                catalogLookupKeys.delete(input);
            }
            showLookupMessage('No se pudo consultar el catálogo. Verifica tu conexión e inténtalo de nuevo.', true);
        }
    };

    form.querySelectorAll('[data-plaza-catalog-key]').forEach((input) => {
        input.addEventListener('change', () => {
            clearCatalogSelectionData(input);
            loadCatalogValues(input);
        });
        if (
            input.value.trim()
            && !form.hasAttribute('data-automatic-teaching-creation')
            && !form.hasAttribute('data-preserve-catalog-values')
        ) {
            loadCatalogValues(input, 'key', false);
        }
    });

    form.querySelectorAll('[data-plaza-catalog-diagonal]').forEach((input) => {
        input.addEventListener('change', () => {
            clearCatalogSelectionData(input);
            loadCatalogValues(input, 'diagonal');
        });

        if (input.value.trim() && !form.hasAttribute('data-preserve-catalog-values')) {
            loadCatalogValues(input, 'diagonal', false);
        }
    });

    form.addEventListener('reset', () => {
        window.setTimeout(() => {
            form.querySelectorAll('[data-plaza-catalog-key], [data-plaza-catalog-diagonal]').forEach((input) => {
                catalogLookupKeys.delete(input);
            });
            form.querySelectorAll('[data-plaza-suggestions-panel]').forEach((panel) => {
                panel.hidden = true;
            });
            form.querySelectorAll('[aria-expanded]').forEach((input) => {
                input.setAttribute('aria-expanded', 'false');
            });
            showLookupMessage('');
        }, 0);
    });

    const assignmentFields = form.querySelectorAll('[data-plaza-assignment]');
    if (assignmentFields.length > 0) {
        form.addEventListener('submit', () => {
            assignmentFields.forEach((field) => {
                field.disabled = !field.value.trim();
            });
        });
    }

    const suggestionInputs = form.querySelectorAll('[data-plaza-suggestions], [data-diagonal-suggestions]');

    if ((suggestionsUrl || diagonalSuggestionsUrl) && suggestionInputs.length > 0) {
        suggestionInputs.forEach((suggestionInput) => {
            if (!(suggestionInput instanceof HTMLInputElement)) {
                return;
            }

            const isDiagonalInput = suggestionInput.hasAttribute('data-diagonal-suggestions');
            const suggestionEndpoint = isDiagonalInput ? diagonalSuggestionsUrl : suggestionsUrl;

            if (!suggestionEndpoint) {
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
                suggestionInput.value = isDiagonalInput ? plaza.diagonal : plaza.clave_presupuestal;
                closeSuggestions();
                suggestionInput.focus();
                suggestionInput.dispatchEvent(new Event('change', { bubbles: true }));
            };
            const showNoSuggestions = () => {
                const message = document.createElement('div');
                message.setAttribute('role', 'option');
                message.setAttribute('aria-disabled', 'true');
                message.className = 'px-3 py-2 text-sm text-gray-500';
                message.textContent = isDiagonalInput
                    ? 'No se encontraron diagonales disponibles.'
                    : 'No se encontraron plazas disponibles.';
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
                        const suggestionUrl = new URL(suggestionEndpoint, window.location.origin);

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
                            const primaryValue = isDiagonalInput ? plaza.diagonal : plaza.clave_presupuestal;
                            const button = document.createElement('button');
                            button.type = 'button';
                            button.setAttribute('role', 'option');
                            button.setAttribute('aria-selected', 'false');
                            button.setAttribute(
                                'aria-label',
                                [
                                    primaryValue,
                                    isDiagonalInput ? plaza.clave_presupuestal : null,
                                    plaza.descripcion_plaza,
                                    plaza.categoria,
                                ]
                                    .filter(Boolean)
                                    .join(', '),
                            );
                            button.className = 'flex w-full flex-col items-start rounded-md px-3 py-2 text-left text-sm hover:bg-rose-50 focus:bg-rose-50 focus:outline-none';
                            button.addEventListener('mousedown', (event) => event.preventDefault());
                            button.addEventListener('click', () => selectSuggestion(plaza));

                            const key = document.createElement('span');
                            key.className = 'font-semibold text-gray-900';
                            key.textContent = primaryValue;
                            button.append(key);

                            const description = [
                                isDiagonalInput ? plaza.clave_presupuestal : null,
                                plaza.descripcion_plaza,
                                plaza.categoria,
                            ]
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
                                (plaza) => {
                                    const value = isDiagonalInput ? plaza.diagonal : plaza.clave_presupuestal;

                                    return typeof value === 'string'
                                        && value.trim().toUpperCase() === search.toUpperCase();
                                },
                            );

                            if (exactMatch) {
                                loadCatalogValues(suggestionInput, isDiagonalInput ? 'diagonal' : 'key');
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
            form.addEventListener('reset', () => {
                window.setTimeout(() => {
                    window.clearTimeout(suggestionTimeout);
                    activeSuggestionRequest?.abort();
                    activeSuggestionRequest = null;
                    closeSuggestions();
                }, 0);
            });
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
    const menuCloseButton = mobileMenu.querySelector('[data-navbar-close]');
    const desktopMenu = document.querySelector('#desktop-sidebar-navigation');
    const sidebarBackdrop = document.querySelector('[data-sidebar-backdrop]');
    const appWorkspace = document.querySelector('.app-workspace');
    const desktopSidebarQuery = window.matchMedia('(min-width: 1280px)');

    const setMenuOpen = (isOpen) => {
        const isDesktop = desktopSidebarQuery.matches;
        const isDrawerOpen = isOpen && !isDesktop;

        menuToggle.setAttribute('aria-expanded', String(isDrawerOpen));
        menuToggle.setAttribute(
            'aria-label',
            isDrawerOpen ? 'Cerrar menú de navegación' : 'Abrir menú de navegación',
        );

        if (isDrawerOpen) {
            mobileMenu.classList.remove('hidden');
            window.requestAnimationFrame(() => {
                if (menuToggle.getAttribute('aria-expanded') === 'true') {
                    mobileMenu.classList.remove('-translate-x-full');
                }
            });
        } else {
            mobileMenu.classList.add('-translate-x-full');
            window.setTimeout(() => {
                if (menuToggle.getAttribute('aria-expanded') !== 'true') {
                    mobileMenu.classList.add('hidden');
                }
            }, 300);
        }

        mobileMenu.setAttribute('aria-hidden', String(!isDrawerOpen));
        mobileMenu.inert = !isDrawerOpen;
        sidebarBackdrop?.classList.toggle('hidden', !isDrawerOpen);
        document.body.classList.toggle('overflow-hidden', isDrawerOpen);
        if (appWorkspace) {
            appWorkspace.inert = isDrawerOpen;
        }

        if (desktopMenu) {
            desktopMenu.setAttribute('aria-hidden', String(!isDesktop));
            desktopMenu.inert = !isDesktop;
        }

        menuIcon?.classList.toggle('hidden', isDrawerOpen);
        closeIcon?.classList.toggle('hidden', !isDrawerOpen);
    };

    menuToggle.addEventListener('click', () => {
        setMenuOpen(menuToggle.getAttribute('aria-expanded') !== 'true');
    });

    menuCloseButton?.addEventListener('click', () => setMenuOpen(false));

    mobileMenu.addEventListener('click', (event) => {
        if (event.target instanceof Element && event.target.closest('a')) {
            setMenuOpen(false);
        }
    });

    sidebarBackdrop?.addEventListener('click', () => setMenuOpen(false));
    desktopSidebarQuery.addEventListener('change', () => setMenuOpen(false));
    setMenuOpen(false);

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
    convocatoriaForm.querySelectorAll('[data-alternative-checkbox]').forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            const number = checkbox.getAttribute('data-alternative-checkbox');
            const alternativeInput = convocatoriaForm.querySelector(`[data-alternative-value="${number}"]`);

            if (alternativeInput instanceof HTMLTextAreaElement) {
                alternativeInput.required = checkbox.checked;
            }
        });
    });
    const openOnlySections = convocatoriaForm.querySelectorAll('[data-open-convocatoria-only]');
    const startDateInput = convocatoriaForm.querySelector('[name="fecha_inicio"]');
    const endDateInput = convocatoriaForm.querySelector('[name="fecha_fin"]');
    const personnelTypeInput = convocatoriaForm.querySelector('[name="tipo_personal"]');
    const closingGuidance = convocatoriaForm.querySelector('[data-convocatoria-closing-guidance]');
    const generalDeadlineLabel = convocatoriaForm.querySelector('[data-global-deadline-label]');
    const generalDeadlineWarning = convocatoriaForm.querySelector('[data-global-deadline-warning]');
    const publicationValidityDays = Number(convocatoriaForm.dataset.publicationValidityDays ?? '60');
    const nonTeachingScheduleFields = convocatoriaForm.querySelectorAll('[data-non-teaching-schedule-offset]');
    const isAutoClose = convocatoriaForm.hasAttribute('data-auto-close-end');
    const isPublicationDrivenCreation = convocatoriaForm.hasAttribute('data-publication-driven-creation');
    const isEditableAutomaticClosingDate = convocatoriaForm.hasAttribute('data-editable-auto-close-end');
    const convocatoriaNumberInput = convocatoriaForm.querySelector('[name="numero_convocatoria"]');
    const numberSuggestionValueInput = convocatoriaForm.querySelector('[name="numero_convocatoria_sugerido"]');
    const numberSuggestionStatus = convocatoriaForm.querySelector('[data-number-suggestion-status]');
    const publicationDateForNumber = convocatoriaForm.querySelector('[name="fecha_publicacion"]');
    const isEditingConvocatoria = convocatoriaForm.hasAttribute('data-editing-convocatoria');
    const initialClassification = [
        convocatoriaForm.querySelector('[name="tipo_concurso"]')?.value,
        convocatoriaForm.querySelector('[name="tipo_personal"]')?.value,
    ].join('|');
    const initialConvocatoriaNumber = convocatoriaNumberInput instanceof HTMLInputElement
        ? convocatoriaNumberInput.value
        : '';
    let suggestedConvocatoriaNumber = convocatoriaForm.dataset.numberInitialSuggestion || initialConvocatoriaNumber;
    let numberWasEdited = initialConvocatoriaNumber.trim().toUpperCase()
        !== suggestedConvocatoriaNumber.trim().toUpperCase();
    let activeNumberSuggestionRequest = null;
    let endDateWasEdited = Boolean(endDateInput?.value) && !isPublicationDrivenCreation;

    const currentClassification = () => [
        convocatoriaForm.querySelector('[name="tipo_concurso"]')?.value,
        convocatoriaForm.querySelector('[name="tipo_personal"]')?.value,
    ].join('|');

    const updateConvocatoriaNumberSuggestion = async () => {
        if (!(convocatoriaNumberInput instanceof HTMLInputElement)) {
            return;
        }

        activeNumberSuggestionRequest?.abort();
        activeNumberSuggestionRequest = null;

        if (numberWasEdited) {
            return;
        }

        if (isEditingConvocatoria && currentClassification() === initialClassification) {
            convocatoriaNumberInput.value = initialConvocatoriaNumber;
            suggestedConvocatoriaNumber = initialConvocatoriaNumber;

            if (numberSuggestionValueInput instanceof HTMLInputElement) {
                numberSuggestionValueInput.value = '';
            }

            if (numberSuggestionStatus instanceof HTMLElement) {
                numberSuggestionStatus.hidden = true;
                numberSuggestionStatus.textContent = '';
            }

            return;
        }

        const publicationDate = publicationDateForNumber instanceof HTMLInputElement
            ? publicationDateForNumber.value
            : convocatoriaForm.dataset.publicationDate;
        const tipoConcurso = convocatoriaForm.querySelector('[name="tipo_concurso"]')?.value;
        const tipoPersonal = convocatoriaForm.querySelector('[name="tipo_personal"]')?.value;

        if (!publicationDate || !tipoConcurso || !tipoPersonal) {
            return;
        }

        const request = new AbortController();
        activeNumberSuggestionRequest = request;

        try {
            const suggestionUrl = new URL(convocatoriaForm.dataset.numberSuggestionUrl, window.location.origin);
            suggestionUrl.searchParams.set('fecha_publicacion', publicationDate);
            suggestionUrl.searchParams.set('tipo_concurso', tipoConcurso);
            suggestionUrl.searchParams.set('tipo_personal', tipoPersonal);
            const response = await fetch(suggestionUrl, {
                headers: { Accept: 'application/json' },
                signal: request.signal,
            });
            const payload = await response.json();

            if (activeNumberSuggestionRequest !== request || numberWasEdited) {
                return;
            }

            if (!response.ok || typeof payload.numero_convocatoria !== 'string') {
                throw new Error('No se pudo obtener un número sugerido válido.');
            }

            convocatoriaNumberInput.value = payload.numero_convocatoria;
            suggestedConvocatoriaNumber = payload.numero_convocatoria;

            if (numberSuggestionValueInput instanceof HTMLInputElement) {
                numberSuggestionValueInput.value = payload.numero_convocatoria;
            }

            if (numberSuggestionStatus instanceof HTMLElement) {
                numberSuggestionStatus.hidden = true;
                numberSuggestionStatus.textContent = '';
            }
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            if (activeNumberSuggestionRequest === request && numberSuggestionStatus instanceof HTMLElement) {
                numberSuggestionStatus.textContent = 'No se pudo actualizar la sugerencia. Verifica tu conexión e inténtalo de nuevo.';
                numberSuggestionStatus.hidden = false;
            }
        }
    };

    convocatoriaNumberInput?.addEventListener('input', () => {
        numberWasEdited = convocatoriaNumberInput.value.trim().toUpperCase()
            !== suggestedConvocatoriaNumber.trim().toUpperCase();
    });

    const toDateInputValue = (date) => [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');

    const nonWorkingDates = new Set(JSON.parse(convocatoriaForm.dataset.nonWorkingDates || '[]'));
    const isBusinessDay = (date) => date.getDay() !== 0
        && date.getDay() !== 6
        && !nonWorkingDates.has(toDateInputValue(date));

    const addWeekdays = (dateValue, weekdays) => {
        const date = new Date(`${dateValue}T00:00:00`);

        if (Number.isNaN(date.getTime())) {
            return '';
        }

        let remainingWeekdays = weekdays;

        while (remainingWeekdays > 0) {
            date.setDate(date.getDate() + 1);

            if (isBusinessDay(date)) {
                remainingWeekdays -= 1;
            }
        }

        return toDateInputValue(date);
    };

    const nextBusinessDay = (dateValue) => {
        const date = new Date(`${dateValue}T00:00:00`);

        if (Number.isNaN(date.getTime())) {
            return '';
        }

        while (!isBusinessDay(date)) {
            date.setDate(date.getDate() + 1);
        }

        return toDateInputValue(date);
    };

    const addNaturalDays = (dateValue, days) => nextBusinessDay(
        addCalendarDays(dateValue, days - 1),
    );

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

    const updateAutomaticClosingDateSummary = () => {
        const publicationDateField = convocatoriaForm.querySelector('[name="fecha_publicacion"]');
        const closingDateSummary = convocatoriaForm.querySelector('[data-automatic-closing-date]');
        const receptionStart = startDateInput?.value || publicationDateField?.value;

        if (
            receptionStart
            && endDateInput?.value
            && closingDateSummary
        ) {
            closingDateSummary.textContent = `${formatDate(receptionStart)} al ${formatDate(endDateInput.value)}`;
        }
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
        const generalDeadline = addNaturalDays(publicationDate, publicationValidityDays);

        if (generalDeadlineLabel) {
            const period = `${publicationValidityDays} días naturales`;
            generalDeadlineLabel.textContent = `Límite general para todo el proceso: ${formatDate(generalDeadline)} (${period} desde la publicación).`;
        }

        const reviewStart = nextBusinessDay(addCalendarDays(endDateInput.value, 1));
        const preliminaryMinimum = addWeekdays(reviewStart, 15);
        const preliminaryMaximum = addWeekdays(reviewStart, 30);
        const scheduleReviewStart = convocatoriaForm.querySelector('[data-schedule-review-start]');
        const schedulePreliminary = convocatoriaForm.querySelector('[data-schedule-preliminary]');
        const scheduleInconformity = convocatoriaForm.querySelector('[data-schedule-inconformity]');
        const scheduleGlobal = convocatoriaForm.querySelector('[data-schedule-global]');

        if (scheduleReviewStart) {
            scheduleReviewStart.textContent = formatDate(reviewStart);
        }
        if (schedulePreliminary) {
            schedulePreliminary.textContent = `${formatDate(preliminaryMinimum)} al ${formatDate(preliminaryMaximum)} (15–30 días hábiles)`;
        }
        if (scheduleInconformity) {
            scheduleInconformity.textContent = '10 días naturales después del preliminar';
        }
        if (scheduleGlobal) {
            scheduleGlobal.textContent = `${formatDate(generalDeadline)} (60 días naturales desde la publicación)`;
        }

        if (generalDeadlineWarning) {
            generalDeadlineWarning.hidden = !endDateInput.value || endDateInput.value <= generalDeadline;
        }
    };

    const updateNonTeachingScheduleDates = () => {
        if (!(endDateInput instanceof HTMLInputElement) || !endDateInput.value) {
            return;
        }

        nonTeachingScheduleFields.forEach((field) => {
            if (!(field instanceof HTMLInputElement)) {
                return;
            }

            const offset = Number(field.dataset.nonTeachingScheduleOffset);
            const generatedDate = addCalendarDays(endDateInput.value, offset);

            if (!field.dataset.scheduleEdited && field.value === field.dataset.generatedDate) {
                field.value = generatedDate;
            }

            field.dataset.generatedDate = generatedDate;
        });
    };

    nonTeachingScheduleFields.forEach((field) => {
        if (!(field instanceof HTMLInputElement)) {
            return;
        }

        field.dataset.generatedDate = field.dataset.nonTeachingScheduleInitial || field.value;
        if (field.value !== field.dataset.generatedDate) {
            field.dataset.scheduleEdited = 'true';
        }
        field.addEventListener('input', () => {
            field.dataset.scheduleEdited = 'true';
        });
    });

    if (isPublicationDrivenCreation) {
        const publicationDateField = convocatoriaForm.querySelector('[name="fecha_publicacion"]');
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
            const reviewDeadline = addNaturalDays(publicationDateField.value, publicationValidityDays);
            if (!isEditableAutomaticClosingDate || !endDateWasEdited) {
                endDateInput.value = closingDate;
            }
            startDateInput.value = publicationDateField.value;
            convocatoriaForm.dataset.publicationDate = publicationDateField.value;

            updateAutomaticClosingDateSummary();

            if (reviewDeadlineSummary) {
                reviewDeadlineSummary.textContent = formatDate(reviewDeadline);
            }

            updateNonTeachingScheduleDates();
            updateClosingDateRules();
        };

        if (
            isEditableAutomaticClosingDate
            && publicationDateField instanceof HTMLInputElement
            && endDateInput?.value
        ) {
            endDateWasEdited = endDateInput.value !== addWeekdays(publicationDateField.value, 10);
        }

        publicationDateField?.addEventListener('change', updateAutomaticSchedule);
        publicationDateField?.addEventListener('change', updateConvocatoriaNumberSuggestion);
        updateAutomaticSchedule();
    }

    if (startDateInput && endDateInput) {
        endDateInput.addEventListener('change', () => {
            endDateWasEdited = true;
            updateAutomaticClosingDateSummary();
            updateNonTeachingScheduleDates();
            updateClosingDateRules();
        });

        startDateInput.addEventListener('change', () => {
            if (isAutoClose && startDateInput.value && !endDateWasEdited) {
                endDateInput.value = addWeekdays(startDateInput.value, 10);
            }

            updateClosingDateRules();
            updateAutomaticClosingDateSummary();
        });
    }

    if (isAutoClose && startDateInput?.value && endDateInput && !endDateWasEdited) {
        endDateInput.value = addWeekdays(startDateInput.value, 10);
    }

    updateAutomaticClosingDateSummary();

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
        updateConvocatoriaNumberSuggestion();
    }));
    updateConvocatoriaDetails();
    updateClosingDateRules();

    if (!isEditingConvocatoria) {
        updateConvocatoriaNumberSuggestion();
    }

    convocatoriaForm.addEventListener('reset', () => {
        window.setTimeout(() => {
            activeNumberSuggestionRequest?.abort();
            suggestedConvocatoriaNumber = convocatoriaForm.dataset.numberInitialSuggestion || initialConvocatoriaNumber;
            numberWasEdited = initialConvocatoriaNumber.trim().toUpperCase()
                !== suggestedConvocatoriaNumber.trim().toUpperCase();
            endDateWasEdited = Boolean(endDateInput?.value) && !isPublicationDrivenCreation;

            const publicationDateField = convocatoriaForm.querySelector('[name="fecha_publicacion"]');
            if (
                isPublicationDrivenCreation
                && isEditableAutomaticClosingDate
                && publicationDateField instanceof HTMLInputElement
                && endDateInput instanceof HTMLInputElement
            ) {
                endDateWasEdited = Boolean(endDateInput.value)
                    && endDateInput.value !== addWeekdays(publicationDateField.value, 10);
            }

            nonTeachingScheduleFields.forEach((field) => {
                if (field instanceof HTMLInputElement) {
                    delete field.dataset.scheduleEdited;
                    field.dataset.generatedDate = field.dataset.nonTeachingScheduleInitial || field.value;
                }
            });

            convocatoriaForm.querySelectorAll('[data-alternative-checkbox]').forEach((checkbox) => {
                checkbox.dispatchEvent(new Event('change', { bubbles: true }));
            });
            typeControls.forEach((control) => {
                control.dispatchEvent(new Event('change', { bubbles: true }));
            });
            publicationDateField?.dispatchEvent(new Event('change', { bubbles: true }));
            startDateInput?.dispatchEvent(new Event('change', { bubbles: true }));

            if (!isEditingConvocatoria) {
                updateNonTeachingScheduleDates();
            }

            updateAutomaticClosingDateSummary();
            updateClosingDateRules();
        }, 0);
    });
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
    const returnModalComments = returnModal.querySelector('[data-return-comments]');
    const returnModalCancel = returnModal.querySelector('[data-return-cancel]');
    const returnModalConfirm = returnModal.querySelector('[data-return-confirm]');
    let returnForm = null;
    let returnPreviousFocus = null;

    returnModalComments?.addEventListener('input', () => {
        if (returnModalComments instanceof HTMLTextAreaElement) {
            returnModalComments.setCustomValidity('');
        }
    });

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
            if (returnModalComments instanceof HTMLTextAreaElement) {
                returnModalComments.value = '';
                window.setTimeout(() => returnModalComments.focus(), 0);
            }
            setReturnModalOpen(true);
        });
    });

    returnModalCancel?.addEventListener('click', () => setReturnModalOpen(false));
    returnModalConfirm?.addEventListener('click', () => {
        if (!returnForm) {
            return;
        }

        if (!(returnModalComments instanceof HTMLTextAreaElement)
            || returnModalComments.value.trim().length < 3) {
            returnModalComments?.focus();
            returnModalComments?.setCustomValidity('Escribe al menos 3 caracteres con las observaciones.');
            returnModalComments?.reportValidity();
            return;
        }

        returnModalComments.setCustomValidity('');
        returnForm.querySelectorAll('input[name="comentarios_revision"]').forEach((input) => input.remove());
        const commentsInput = document.createElement('input');
        commentsInput.type = 'hidden';
        commentsInput.name = 'comentarios_revision';
        commentsInput.value = returnModalComments.value.trim();
        returnForm.appendChild(commentsInput);
        returnForm.submit();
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

const initializePdfViewers = (root = document) => {
    root.querySelectorAll('[data-pdf-viewer]').forEach((pdfViewer) => {
        if (pdfViewer.dataset.interactionsInitialized === 'true') {
            return;
        }

        pdfViewer.dataset.interactionsInitialized = 'true';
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
};

initializePdfViewers();

const initializeApplicationCarousels = (root = document) => {
    root.querySelectorAll('[data-application-carousel]').forEach((carousel) => {
        if (carousel.dataset.interactionsInitialized === 'true') {
            return;
        }

        carousel.dataset.interactionsInitialized = 'true';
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
};

initializeApplicationCarousels();

document.addEventListener('app:content-updated', (event) => {
    const root = event.detail?.root;

    if (!(root instanceof HTMLElement)) {
        return;
    }

    initializePdfViewers(root);
    initializeApplicationCarousels(root);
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

const asyncPageFeedback = document.querySelector('[data-async-page-feedback]');
let asyncPageFeedbackTimer;

const showAsyncPageFeedback = (message, tone = 'info') => {
    if (!(asyncPageFeedback instanceof HTMLElement)) {
        return;
    }

    window.clearTimeout(asyncPageFeedbackTimer);
    asyncPageFeedback.textContent = message;
    asyncPageFeedback.setAttribute('role', tone === 'error' ? 'alert' : 'status');
    asyncPageFeedback.classList.remove(
        'hidden',
        'border-sky-200',
        'bg-sky-50',
        'text-sky-900',
        'border-emerald-200',
        'bg-emerald-50',
        'text-emerald-900',
        'border-red-200',
        'bg-red-50',
        'text-red-900',
    );

    const toneClasses = tone === 'error'
        ? ['border-red-200', 'bg-red-50', 'text-red-900']
        : tone === 'success'
            ? ['border-emerald-200', 'bg-emerald-50', 'text-emerald-900']
            : ['border-sky-200', 'bg-sky-50', 'text-sky-900'];

    asyncPageFeedback.classList.add(...toneClasses);
    asyncPageFeedbackTimer = window.setTimeout(() => {
        asyncPageFeedback.classList.add('hidden');
    }, 6500);
};

const initializeOfficeUploadCards = (root = document) => {
    root.querySelectorAll('[data-office-upload-card]').forEach((card) => {
        if (!(card instanceof HTMLElement) || card.dataset.officeInitialized === 'true') {
            return;
        }

        card.dataset.officeInitialized = 'true';
        const input = card.querySelector('[data-office-file-input]');
        const selected = card.querySelector('[data-office-selected]');
        const name = card.querySelector('[data-office-file-name]');
        const remove = card.querySelector('[data-office-remove]');

        if (!(input instanceof HTMLInputElement)
            || !(selected instanceof HTMLElement)
            || !(name instanceof HTMLElement)
            || !(remove instanceof HTMLElement)) {
            return;
        }

        const reset = () => {
            input.value = '';
            selected.classList.add('hidden');
            selected.classList.remove('flex');
            card.animate(
                [{ opacity: 0.65, transform: 'scale(0.995)' }, { opacity: 1, transform: 'scale(1)' }],
                { duration: 160, easing: 'ease-out' },
            );
        };

        input.addEventListener('change', () => {
            const file = input.files?.[0];

            if (!file) {
                reset();
                return;
            }

            name.textContent = file.name;
            selected.classList.remove('hidden');
            selected.classList.add('flex');
            card.animate(
                [
                    { transform: 'scale(0.985)', boxShadow: '0 0 0 rgba(5,150,105,0)' },
                    { transform: 'scale(1)', boxShadow: '0 8px 24px rgba(5,150,105,0.12)' },
                ],
                { duration: 260, easing: 'ease-out' },
            );
        });

        remove.addEventListener('click', reset);
    });
};

const initializePdfUploadCards = (root = document) => {
    root.querySelectorAll('[data-pdf-upload-card]').forEach((card) => {
        if (card instanceof HTMLElement && card.dataset.pdfInitialized === 'true') {
            return;
        }

        if (!(card instanceof HTMLElement)) {
            return;
        }

        card.dataset.pdfInitialized = 'true';
        const input = card.querySelector('[data-pdf-input]');
        const selected = card.querySelector('[data-pdf-selected]');
        const name = card.querySelector('[data-pdf-name]');
        const remove = card.querySelector('[data-pdf-remove]');

        if (!(input instanceof HTMLInputElement) || !(selected instanceof HTMLElement)
            || !(name instanceof HTMLElement) || !(remove instanceof HTMLElement)) {
            return;
        }

        const resetSelection = (animate = false) => {
            input.value = '';
            selected.classList.add('hidden');
            selected.classList.remove('flex');
            remove.classList.add('hidden');
            remove.classList.remove('inline-flex');
            card.classList.remove('border-emerald-300', 'bg-emerald-50/30');

            if (animate) {
                card.animate(
                    [{ opacity: 0.55, transform: 'scale(0.995)' }, { opacity: 1, transform: 'scale(1)' }],
                    { duration: 180, easing: 'ease-out' },
                );
            }
        };

        input.addEventListener('change', () => {
            const file = input.files?.[0];

            if (!file) {
                resetSelection();
                return;
            }

            if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
                resetSelection();
                window.alert('Selecciona únicamente un archivo PDF.');
                return;
            }

            name.textContent = file.name;
            selected.classList.remove('hidden');
            selected.classList.add('flex');
            remove.classList.remove('hidden');
            remove.classList.add('inline-flex');
            card.classList.add('border-emerald-300', 'bg-emerald-50/30');
            card.animate(
                [
                    { transform: 'scale(0.985)', boxShadow: '0 0 0 rgba(5,150,105,0)' },
                    { transform: 'scale(1)', boxShadow: '0 8px 24px rgba(5,150,105,0.12)' },
                ],
                { duration: 260, easing: 'ease-out' },
            );
        });

        remove.addEventListener('click', () => resetSelection(true));
    });

    root.querySelectorAll('[data-clear-pdf-files]').forEach((button) => {
        if (!(button instanceof HTMLElement) || button.dataset.pdfClearInitialized === 'true') {
            return;
        }

        button.dataset.pdfClearInitialized = 'true';
        button.addEventListener('click', () => {
            const form = button.closest('form');
            form?.querySelectorAll('[data-pdf-input]').forEach((input) => {
                if (input instanceof HTMLInputElement) {
                    input.value = '';
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
            form?.querySelectorAll('[data-pdf-selected]').forEach((selected) => {
                if (selected instanceof HTMLElement) {
                    selected.classList.add('hidden');
                    selected.classList.remove('flex');
                }
            });
            form?.querySelectorAll('[data-pdf-remove]').forEach((remove) => {
                if (remove instanceof HTMLElement) {
                    remove.classList.add('hidden');
                    remove.classList.remove('inline-flex');
                }
            });
            form?.querySelectorAll('[data-pdf-upload-card]').forEach((card) => {
                if (card instanceof HTMLElement) {
                    card.classList.remove('border-emerald-300', 'bg-emerald-50/30');
                }
            });
        });
    });
};

const initializeCatalogInlineViewer = (root = document) => {
    root.querySelectorAll('[data-catalog-card]').forEach((card) => {
        if (!(card instanceof HTMLElement) || card.dataset.inlineInitialized === 'true') {
            return;
        }

        card.dataset.inlineInitialized = 'true';
        const panel = card.querySelector('[data-catalog-inline-panel]');
        const title = card.querySelector('[data-catalog-inline-title]');
        const loading = card.querySelector('[data-catalog-inline-loading]');
        const status = card.querySelector('[data-catalog-inline-status]');
        const grid = card.querySelector('[data-catalog-inline-grid]');
        const gridHead = card.querySelector('[data-catalog-inline-head]');
        const gridBody = card.querySelector('[data-catalog-inline-body]');
        const saveButton = card.querySelector('[data-catalog-inline-save]');
        const closeButton = card.querySelector('[data-catalog-inline-close]');
        let updateUrl = null;
        let originalRows = [];
        let changedCells = new Map();

        const closePanel = () => {
            panel?.classList.add('hidden');
        };

        card.querySelectorAll('[data-catalog-inline-open]').forEach((button) => {
            button.addEventListener('click', async () => {
                const previewUrl = button.dataset.catalogPreviewUrl;
                updateUrl = button.dataset.catalogUpdateUrl ?? null;
                changedCells = new Map();

                if (!previewUrl || !(panel instanceof HTMLElement)) {
                    return;
                }

                panel.classList.remove('hidden');
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                loading?.classList.remove('hidden');
                grid?.classList.add('hidden');
                status?.classList.add('hidden');
                if (saveButton instanceof HTMLButtonElement) {
                    saveButton.disabled = true;
                    saveButton.classList.add('opacity-50');
                }

                try {
                    const response = await fetch(previewUrl, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (!response.ok) {
                        throw new Error('No fue posible cargar el Excel seleccionado.');
                    }

                    const data = await response.json();
                    originalRows = Array.isArray(data.filas) ? data.filas : [];
                    if (title instanceof HTMLElement) {
                        title.textContent = `${data.archivo?.nombre ?? 'Catálogo'} · ${data.hoja ?? 'Hoja 1'}`;
                    }

                    gridHead?.replaceChildren();
                    gridBody?.replaceChildren();
                    const columnCount = originalRows.reduce(
                        (highest, row) => Math.max(highest, Array.isArray(row) ? row.length : 0),
                        0,
                    );
                    const headerRow = originalRows[0] ?? [];

                    if (gridHead instanceof HTMLElement) {
                        const headRow = document.createElement('tr');
                        const corner = document.createElement('th');
                        corner.className = 'sticky left-0 top-0 z-20 border-b border-r border-gray-300 bg-slate-100 px-3 py-2 text-left text-xs text-gray-500';
                        corner.textContent = '#';
                        headRow.appendChild(corner);

                        for (let column = 1; column <= columnCount; column += 1) {
                            const header = document.createElement('th');
                            header.className = 'sticky top-0 z-10 border-b border-r border-gray-300 bg-slate-100 px-3 py-2 text-left text-xs font-semibold text-gray-700';
                            header.textContent = String(headerRow[column - 1] ?? String.fromCharCode(64 + column));
                            headRow.appendChild(header);
                        }
                        gridHead.appendChild(headRow);
                    }

                    if (gridBody instanceof HTMLElement) {
                        originalRows.forEach((row, rowIndex) => {
                            if (rowIndex === 0) {
                                return;
                            }

                            const tableRow = document.createElement('tr');
                            const rowHeader = document.createElement('th');
                            rowHeader.className = 'sticky left-0 z-[1] border-b border-r border-gray-300 bg-slate-100 px-3 py-2 text-xs text-gray-500';
                            rowHeader.textContent = String(rowIndex + 1);
                            tableRow.appendChild(rowHeader);

                            for (let columnIndex = 0; columnIndex < columnCount; columnIndex += 1) {
                                const editable = document.createElement('td');
                                editable.className = 'min-w-[9rem] border-b border-r border-gray-200 px-3 py-2 outline-none transition focus:bg-emerald-50';
                                editable.contentEditable = 'true';
                                editable.dataset.row = String(rowIndex + 1);
                                editable.dataset.column = String(columnIndex + 1);
                                editable.textContent = String(Array.isArray(row) ? row[columnIndex] ?? '' : '');

                                editable.addEventListener('input', () => {
                                    const rowNumber = Number(editable.dataset.row);
                                    const columnNumber = Number(editable.dataset.column);
                                    const key = `${rowNumber}:${columnNumber}`;
                                    const originalValue = String(originalRows[rowNumber - 1]?.[columnNumber - 1] ?? '');

                                    if (editable.textContent === originalValue) {
                                        changedCells.delete(key);
                                        editable.classList.remove('bg-amber-50');
                                    } else {
                                        changedCells.set(key, {
                                            fila: rowNumber,
                                            columna: columnNumber,
                                            valor: editable.textContent,
                                        });
                                        editable.classList.add('bg-amber-50');
                                    }

                                    if (saveButton instanceof HTMLButtonElement) {
                                        saveButton.disabled = changedCells.size === 0;
                                        saveButton.classList.toggle('opacity-50', changedCells.size === 0);
                                    }
                                });

                                tableRow.appendChild(editable);
                            }
                            gridBody.appendChild(tableRow);
                        });
                    }

                    loading?.classList.add('hidden');
                    grid?.classList.remove('hidden');
                    if (data.limitado && status instanceof HTMLElement) {
                        status.textContent = 'Vista limitada a las primeras 500 filas y 50 columnas.';
                        status.classList.remove('hidden');
                    }
                } catch (error) {
                    loading?.classList.add('hidden');
                    if (status instanceof HTMLElement) {
                        status.textContent = error instanceof Error ? error.message : 'No fue posible cargar el Excel.';
                        status.classList.remove('hidden');
                    }
                }
            });
        });

        closeButton?.addEventListener('click', closePanel);

        saveButton?.addEventListener('click', async () => {
            if (!updateUrl || changedCells.size === 0) {
                return;
            }

            saveButton.disabled = true;
            saveButton.textContent = 'Guardando...';

            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                const response = await fetch(updateUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': token ?? '',
                    },
                    body: JSON.stringify({ celdas: Array.from(changedCells.values()) }),
                });
                const payload = await response.json();
                if (!response.ok) {
                    throw new Error(payload.message || 'No fue posible guardar los cambios.');
                }

                if (status instanceof HTMLElement) {
                    status.textContent = payload.status || 'El Excel fue actualizado.';
                    status.className = 'border-y border-emerald-200 bg-emerald-50 px-5 py-2 text-sm text-emerald-900';
                    status.classList.remove('hidden');
                }
            } catch (error) {
                if (status instanceof HTMLElement) {
                    status.textContent = error instanceof Error ? error.message : 'No fue posible guardar el Excel.';
                    status.className = 'border-y border-red-200 bg-red-50 px-5 py-2 text-sm text-red-900';
                    status.classList.remove('hidden');
                }
            } finally {
                saveButton.disabled = false;
                saveButton.textContent = 'Guardar cambios';
            }
        });
    });
};

const initializeCatalogSpreadsheetModal = (root = document) => {
    const modal = root.querySelector('[data-catalog-modal]');

    if (!(modal instanceof HTMLElement)) {
        return;
    }

    const title = modal.querySelector('[data-catalog-modal-title]');
    const loading = modal.querySelector('[data-catalog-modal-loading]');
    const status = modal.querySelector('[data-catalog-modal-status]');
    const grid = modal.querySelector('[data-catalog-grid]');
    const gridHead = modal.querySelector('[data-catalog-grid-head]');
    const gridBody = modal.querySelector('[data-catalog-grid-body]');
    const saveButton = modal.querySelector('[data-catalog-modal-save]');
    const closeButton = modal.querySelector('[data-catalog-modal-close]');
    let updateUrl = null;
    let originalRows = [];
    let changedCells = new Map();

    const setOpen = (isOpen) => {
        modal.classList.toggle('hidden', !isOpen);
        modal.classList.toggle('flex', isOpen);
        modal.setAttribute('aria-hidden', String(!isOpen));
        document.body.classList.toggle('overflow-hidden', isOpen);
    };

    const escapeText = (value) => String(value ?? '');

    root.querySelectorAll('[data-catalog-preview-open]').forEach((button) => {
        if (!(button instanceof HTMLElement) || button.dataset.catalogModalInitialized === 'true') {
            return;
        }

        button.dataset.catalogModalInitialized = 'true';
        button.addEventListener('click', async () => {
            const previewUrl = button.dataset.catalogPreviewUrl;
            updateUrl = button.dataset.catalogUpdateUrl ?? null;
            changedCells = new Map();

            if (!previewUrl) {
                return;
            }

            setOpen(true);
            loading?.classList.remove('hidden');
            grid?.classList.add('hidden');
            status?.classList.add('hidden');

            try {
                const response = await fetch(previewUrl, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (!response.ok) {
                    throw new Error('No fue posible abrir el Excel seleccionado.');
                }

                const data = await response.json();
                originalRows = Array.isArray(data.filas) ? data.filas : [];
                if (title instanceof HTMLElement) {
                    title.textContent = `${data.archivo?.nombre ?? 'Catálogo'} · ${data.hoja ?? 'Hoja 1'}`;
                }

                if (gridHead instanceof HTMLElement) gridHead.replaceChildren();
                if (gridBody instanceof HTMLElement) gridBody.replaceChildren();

                const columnCount = originalRows.reduce(
                    (highest, row) => Math.max(highest, Array.isArray(row) ? row.length : 0),
                    0,
                );
                const headerRow = originalRows[0] ?? [];

                if (gridHead instanceof HTMLElement) {
                    const headRow = document.createElement('tr');
                    headRow.className = 'sticky top-0 z-10';
                    const corner = document.createElement('th');
                    corner.className = 'sticky left-0 z-20 border-b border-r border-gray-300 bg-slate-100 px-3 py-2 text-left text-xs text-gray-500';
                    corner.textContent = '#';
                    headRow.appendChild(corner);

                    for (let column = 1; column <= columnCount; column += 1) {
                        const cell = document.createElement('th');
                        cell.className = 'border-b border-r border-gray-300 bg-slate-100 px-3 py-2 text-left text-xs font-semibold text-gray-700';
                        cell.textContent = escapeText(headerRow[column - 1] ?? String.fromCharCode(64 + column));
                        headRow.appendChild(cell);
                    }

                    gridHead.appendChild(headRow);
                }

                if (gridBody instanceof HTMLElement) {
                    originalRows.forEach((row, rowIndex) => {
                        if (rowIndex === 0) {
                            return;
                        }

                        const tableRow = document.createElement('tr');
                        const rowHeader = document.createElement('th');
                        rowHeader.className = 'sticky left-0 z-[1] border-b border-r border-gray-300 bg-slate-100 px-3 py-2 text-left text-xs text-gray-500';
                        rowHeader.textContent = String(rowIndex + 1);
                        tableRow.appendChild(rowHeader);

                        for (let columnIndex = 0; columnIndex < columnCount; columnIndex += 1) {
                            const editable = document.createElement('td');
                            editable.className = 'min-w-[9rem] border-b border-r border-gray-200 px-0 py-0';
                            editable.contentEditable = 'true';
                            editable.setAttribute('role', 'textbox');
                            editable.dataset.row = String(rowIndex + 1);
                            editable.dataset.column = String(columnIndex + 1);
                            editable.textContent = escapeText(Array.isArray(row) ? row[columnIndex] : '');
                            editable.classList.add('cursor-text', 'outline-none', 'transition', 'focus:bg-emerald-50');

                            editable.addEventListener('input', () => {
                                const rowNumber = Number(editable.dataset.row);
                                const columnNumber = Number(editable.dataset.column);
                                const key = `${rowNumber}:${columnNumber}`;
                                const originalValue = escapeText(originalRows[rowNumber - 1]?.[columnNumber - 1]);

                                if (editable.textContent === originalValue) {
                                    changedCells.delete(key);
                                    editable.classList.remove('bg-amber-50');
                                } else {
                                    changedCells.set(key, {
                                        fila: rowNumber,
                                        columna: columnNumber,
                                        valor: editable.textContent,
                                    });
                                    editable.classList.add('bg-amber-50');
                                }

                                if (saveButton instanceof HTMLButtonElement) {
                                    saveButton.disabled = changedCells.size === 0;
                                    saveButton.classList.toggle('opacity-50', changedCells.size === 0);
                                }
                            });

                            tableRow.appendChild(editable);
                        }

                        gridBody.appendChild(tableRow);
                    });
                }

                loading?.classList.add('hidden');
                grid?.classList.remove('hidden');

                if (data.limitado && status instanceof HTMLElement) {
                    status.textContent = 'Vista limitada a las primeras 500 filas y 50 columnas. Los cambios fuera de esta vista no se modificarán.';
                    status.classList.remove('hidden');
                }

                if (saveButton instanceof HTMLButtonElement) {
                    saveButton.disabled = true;
                    saveButton.classList.add('opacity-50');
                }
            } catch (error) {
                loading?.classList.add('hidden');
                if (status instanceof HTMLElement) {
                    status.textContent = error instanceof Error ? error.message : 'No fue posible cargar el Excel.';
                    status.classList.remove('hidden');
                }
            }
        });
    });

    closeButton?.addEventListener('click', () => setOpen(false));
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            setOpen(false);
        }
    });

    saveButton?.addEventListener('click', async () => {
        if (!updateUrl || changedCells.size === 0) {
            return;
        }

        saveButton.disabled = true;
        saveButton.textContent = 'Guardando...';

        try {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const response = await fetch(updateUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': token ?? '',
                },
                body: JSON.stringify({
                    celdas: Array.from(changedCells.values()),
                }),
            });
            const payload = await response.json();

            if (!response.ok) {
                throw new Error(payload.message || 'No fue posible guardar los cambios del Excel.');
            }

            if (status instanceof HTMLElement) {
                status.textContent = payload.status || 'El Excel fue actualizado.';
                status.className = 'border-b border-emerald-200 bg-emerald-50 px-5 py-2 text-sm text-emerald-900';
                status.classList.remove('hidden');
            }

            window.setTimeout(() => window.location.reload(), 900);
        } catch (error) {
            if (status instanceof HTMLElement) {
                status.textContent = error instanceof Error ? error.message : 'No fue posible guardar el Excel.';
                status.className = 'border-b border-red-200 bg-red-50 px-5 py-2 text-sm text-red-900';
                status.classList.remove('hidden');
            }
        } finally {
            saveButton.disabled = false;
            saveButton.textContent = 'Guardar cambios';
        }
    });
};

initializeCatalogInlineViewer();
initializeCatalogSpreadsheetModal();
initializeOfficeUploadCards();
initializePdfUploadCards();
document.addEventListener('app:content-updated', (event) => {
    if (event.detail?.root instanceof HTMLElement) {
        initializePdfUploadCards(event.detail.root);
        initializeOfficeUploadCards(event.detail.root);
        initializeCatalogInlineViewer(event.detail.root);
        initializeCatalogSpreadsheetModal(event.detail.root);
    }
});

document.addEventListener('submit', async (event) => {
    if (event.defaultPrevented || !(event.target instanceof HTMLFormElement)) {
        return;
    }

    const form = event.target;

    if (!form.matches('[data-async-page-update]') || form.dataset.asyncSubmitting === 'true') {
        return;
    }

    event.preventDefault();

    if (!form.checkValidity()) {
        form.reportValidity();

        return;
    }

    const main = document.querySelector('main.app-content');
    const submitter = event.submitter instanceof HTMLButtonElement || event.submitter instanceof HTMLInputElement
        ? event.submitter
        : null;

    if (!(main instanceof HTMLElement)) {
        showAsyncPageFeedback('No se pudo actualizar esta pantalla. Inténtalo de nuevo.', 'error');

        return;
    }

    const submitterWasDisabled = submitter?.disabled ?? false;
    const spinner = document.createElement('span');

    spinner.className = 'ml-2 inline-block h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent align-[-0.2em]';
    spinner.setAttribute('aria-hidden', 'true');
    form.dataset.asyncSubmitting = 'true';
    form.setAttribute('aria-busy', 'true');
    main.setAttribute('aria-busy', 'true');
    main.classList.add('is-page-updating');

    if (submitter) {
        submitter.disabled = true;
        submitter.setAttribute('aria-busy', 'true');

        if (submitter instanceof HTMLButtonElement) {
            submitter.append(spinner);
        }
    }

    const clearBusyState = () => {
        delete form.dataset.asyncSubmitting;
        form.removeAttribute('aria-busy');
        main.removeAttribute('aria-busy');
        main.classList.remove('is-page-updating');

        if (submitter) {
            submitter.disabled = submitterWasDisabled;
            submitter.removeAttribute('aria-busy');
            spinner.remove();
        }
    };

    showAsyncPageFeedback(
        form.querySelector('input[type="file"]') ? 'Subiendo archivo…' : 'Procesando solicitud…',
    );

    try {
        const actionUrl = new URL(form.action, window.location.href);

        if (actionUrl.origin !== window.location.origin) {
            throw new Error('La acción del formulario debe pertenecer a este sitio.');
        }

        const formData = new FormData(form);

        if (submitter?.name) {
            formData.append(submitter.name, submitter.value);
        }

        const response = await fetch(actionUrl, {
            method: form.method.toUpperCase(),
            body: formData,
            credentials: 'same-origin',
            headers: {
                Accept: 'text/html',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const responseUrl = new URL(response.url, window.location.href);

        if (responseUrl.origin !== window.location.origin) {
            throw new Error('La respuesta del servidor redirigió fuera de este sitio.');
        }

        if (response.redirected && responseUrl.pathname.endsWith('/login')) {
            window.location.assign(responseUrl.href);

            return;
        }

        if (!response.ok || !response.headers.get('content-type')?.includes('text/html')) {
            throw new Error(`El servidor no pudo completar la acción (HTTP ${response.status}).`);
        }

        const responseHtml = await response.text();
        const updatedDocument = new DOMParser().parseFromString(responseHtml, 'text/html');
        const updatedMain = updatedDocument.querySelector('main.app-content');

        if (!updatedMain) {
            throw new Error('La respuesta del servidor no contiene el contenido esperado.');
        }

        const openDetails = Array.from(main.querySelectorAll('details'), (details) => details.open);
        const previousScrollBehavior = document.documentElement.style.scrollBehavior;
        const scrollPosition = {
            left: window.scrollX,
            top: window.scrollY,
        };

        main.innerHTML = updatedMain.innerHTML;
        document.title = updatedDocument.title || document.title;
        window.history.replaceState(null, '', responseUrl.href);

        main.querySelectorAll('details').forEach((details, index) => {
            if (typeof openDetails[index] === 'boolean') {
                details.open = openDetails[index];
            }
        });

        document.dispatchEvent(new CustomEvent('app:content-updated', {
            detail: { root: main },
        }));

        document.documentElement.style.scrollBehavior = 'auto';
        window.scrollTo(scrollPosition.left, scrollPosition.top);
        requestAnimationFrame(() => {
            document.documentElement.style.scrollBehavior = previousScrollBehavior;
        });

        clearBusyState();
        main.classList.add('is-page-updated');
        window.setTimeout(() => main.classList.remove('is-page-updated'), 250);
        showAsyncPageFeedback(
            updatedMain.querySelector('[role="alert"]')
                ? 'Revisa los mensajes de error del formulario.'
                : 'La operación se completó correctamente.',
            updatedMain.querySelector('[role="alert"]') ? 'error' : 'success',
        );
    } catch (error) {
        clearBusyState();
        console.error('No se pudo actualizar la página después de la acción.', error);
        showAsyncPageFeedback(
            'No se pudo completar la acción. Revisa tu conexión e inténtalo de nuevo.',
            'error',
        );
    }
});