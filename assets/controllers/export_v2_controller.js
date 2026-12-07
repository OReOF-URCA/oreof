import {Controller} from '@hotwired/stimulus'

export default class extends Controller {
    static values = {
        previewUrl: String,
        downloadUrl: String,
        scopeOptionsUrl: String,
        builderBaseUrl: String,
        defaultPreset: String,
        presets: Object,
    }

    static targets = [
        'form',
        'presetSelect',
        'presetDescription',
        'presetScopeBadge',
        'columnsCountBadge',
        'toggleColumnsButton',
        'inlineColumnsPanel',
        'columnsCatalog',
        'columnInput',
        'columnItem',
        'groupToggle',
        'detailNotice',
        'scopeInput',
        'composantesContainer',
        'composantesSelect',
        'lockedComposante',
        'formationsSelect',
        'parcoursSelect',
        'filterInput',
        'searchInput',
        'alternanceInput',
        'previewFrame',
        'downloadLink',
        'downloadLinkLabel',
        'builderLink',
        'selectAllRows',
        'rowCheckbox',
        'selectionBadge',
        'selectionCount',
    ]

    connect() {
        this.debounceTimer = null
        this.selectedRowIds = new Set()
        this.syncScopeVisibility()
        this.syncDetailState(this.getSelectedPresetCode())
        this.syncGroupToggles()
        this.syncColumnsMeta()
        this.syncLinks()
    }

    disconnect() {
        if (this.debounceTimer) {
            clearTimeout(this.debounceTimer)
        }
    }

    onPresetChange() {
        const code = this.getSelectedPresetCode()
        const preset = this.presetsValue?.[code]

        this.selectedRowIds.clear()
        this.syncDetailState(code)

        if (preset && preset.granularity !== 'detail' && code !== 'custom') {
            const defaults = Array.isArray(preset.defaultColumns) ? preset.defaultColumns : []
            this.columnInputTargets.forEach((checkbox) => {
                checkbox.checked = defaults.includes(checkbox.value)
            })
            if (this.hasAlternanceInputTarget) {
                this.alternanceInputTarget.checked = Boolean(preset.defaultAlternanceOnly)
            }
        }

        this.syncGroupToggles()
        this.syncColumnsMeta()
        this.refresh()
    }

    toggleInlineColumns() {
        if (!this.hasInlineColumnsPanelTarget) {
            return
        }
        const isHidden = this.inlineColumnsPanelTarget.classList.toggle('hidden')
        if (this.hasToggleColumnsButtonTarget) {
            this.toggleColumnsButtonTarget.setAttribute('aria-expanded', isHidden ? 'false' : 'true')
        }
    }

    onColumnToggle() {
        this.switchPresetToCustom()
        this.syncGroupToggles()
        this.syncColumnsMeta()
        this.refresh()
    }

    onGroupToggle(event) {
        const toggle = event.currentTarget
        const groupKey = toggle.dataset.group
        const checked = toggle.checked

        this.columnInputTargets.forEach((checkbox) => {
            if (checkbox.dataset.group === groupKey && !checkbox.disabled) {
                checkbox.checked = checked
            }
        })

        this.switchPresetToCustom()
        this.syncGroupToggles()
        this.syncColumnsMeta()
        this.refresh()
    }

    filterColumnCatalog(event) {
        const query = (event.currentTarget.value || '').trim().toLowerCase()
        this.columnItemTargets.forEach((item) => {
            const text = item.dataset.searchText || ''
            item.classList.toggle('hidden', query !== '' && !text.includes(query))
        })
    }

    onScopeChange() {
        this.selectedRowIds.clear()
        this.syncScopeVisibility()
        this.refreshScopeOptions(true)
        this.refresh()
    }

    onComposantesChange() {
        this.selectedRowIds.clear()
        this.refreshScopeOptions(true)
        this.refresh()
    }

    onFormationsChange() {
        this.selectedRowIds.clear()
        this.refreshScopeOptions(false)
        this.refresh()
    }

    debouncedRefresh() {
        if (this.debounceTimer) {
            clearTimeout(this.debounceTimer)
        }
        this.debounceTimer = setTimeout(() => {
            this.selectedRowIds.clear()
            this.refresh()
        }, 250)
    }

    refresh() {
        const query = this.buildQueryString(false)
        if (this.hasPreviewFrameTarget) {
            this.previewFrameTarget.src = `${this.previewUrlValue}${query ? `?${query}` : ''}`
        }
        this.syncLinks()
    }

    onPreviewLoaded() {
        this.rowCheckboxTargets.forEach((checkbox) => {
            checkbox.checked = this.selectedRowIds.has(checkbox.value)
        })
        this.syncRowSelectionUi()
    }

    toggleAllRows(event) {
        const checked = event.currentTarget.checked
        this.rowCheckboxTargets.forEach((checkbox) => {
            checkbox.checked = checked
            if (checked) {
                this.selectedRowIds.add(checkbox.value)
            } else {
                this.selectedRowIds.delete(checkbox.value)
            }
        })
        this.syncRowSelectionUi()
    }

    onRowSelectionChange(event) {
        const checkbox = event.currentTarget
        if (checkbox.checked) {
            this.selectedRowIds.add(checkbox.value)
        } else {
            this.selectedRowIds.delete(checkbox.value)
        }
        this.syncRowSelectionUi()
    }

    clearRowSelection() {
        this.selectedRowIds.clear()
        this.rowCheckboxTargets.forEach((checkbox) => {
            checkbox.checked = false
        })
        this.syncRowSelectionUi()
    }

    resetFilters() {
        if (!this.hasFormTarget) {
            return
        }

        this.selectedRowIds.clear()
        this.setPresetSelectValue(this.defaultPresetValue || 'custom')

        const allScope = this.scopeInputTargets.find((input) => input.value === 'all')
        if (allScope) {
            allScope.checked = true
        }

        if (this.hasComposantesSelectTarget) {
            this.clearSelect(this.composantesSelectTarget)
        }
        if (this.hasFormationsSelectTarget) {
            this.clearSelect(this.formationsSelectTarget)
        }
        if (this.hasParcoursSelectTarget) {
            this.clearSelect(this.parcoursSelectTarget)
        }

        this.filterInputTargets.forEach((el) => {
            if (el.tagName === 'SELECT') {
                this.clearSelect(el)
            } else {
                el.value = ''
            }
        })

        if (this.hasSearchInputTarget) {
            this.searchInputTarget.value = ''
        }
        if (this.hasAlternanceInputTarget) {
            this.alternanceInputTarget.checked = false
        }

        this.syncScopeVisibility()
        this.refreshScopeOptions(true)
        this.onPresetChange()
    }

    async refreshScopeOptions(includeFormations = true) {
        if (!this.hasScopeOptionsUrlValue || (!this.hasFormationsSelectTarget && !this.hasParcoursSelectTarget)) {
            return
        }

        const params = new window.URLSearchParams()
        if (this.hasLockedComposanteTarget) {
            params.set('composante', this.lockedComposanteTarget.value)
        } else {
            const checkedScope = this.scopeInputTargets.find((input) => input.checked)
            const scope = checkedScope ? checkedScope.value : 'all'
            params.set('composanteScope', scope)
            if (scope === 'selected' && this.hasComposantesSelectTarget) {
                Array.from(this.composantesSelectTarget.selectedOptions).forEach((option) => {
                    if (option.value !== '') {
                        params.append('composantes[]', option.value)
                    }
                })
            }
        }

        if (!includeFormations && this.hasFormationsSelectTarget) {
            Array.from(this.formationsSelectTarget.selectedOptions).forEach((option) => {
                if (option.value !== '') {
                    params.append('formations[]', option.value)
                }
            })
        }

        try {
            const response = await window.fetch(`${this.scopeOptionsUrlValue}?${params.toString()}`, {
                headers: {Accept: 'application/json'},
            })
            if (!response.ok) {
                return
            }
            const data = await response.json()

            if (includeFormations && this.hasFormationsSelectTarget && Array.isArray(data.formations)) {
                this.replaceSelectOptions(this.formationsSelectTarget, data.formations)
            }
            if (this.hasParcoursSelectTarget && Array.isArray(data.parcours)) {
                this.replaceSelectOptions(this.parcoursSelectTarget, data.parcours)
            }
        } catch {
            // Conservation des options actuelles en cas d'erreur réseau transitoire
        }
    }

    replaceSelectOptions(selectEl, items) {
        const previousValues = new Set(Array.from(selectEl.selectedOptions).map((opt) => opt.value))
        const validNextValues = []

        if (selectEl.tomselect) {
            const ts = selectEl.tomselect
            ts.clear(true)
            ts.clearOptions()
            items.forEach((item) => {
                const val = String(item.id)
                ts.addOption({value: val, text: item.label})
                if (previousValues.has(val)) {
                    validNextValues.push(val)
                }
            })
            ts.refreshOptions(false)
            if (validNextValues.length > 0) {
                ts.setValue(validNextValues, true)
            }
            return
        }

        selectEl.innerHTML = ''
        items.forEach((item) => {
            const val = String(item.id)
            const option = document.createElement('option')
            option.value = val
            option.textContent = item.label
            if (previousValues.has(val)) {
                option.selected = true
            }
            selectEl.appendChild(option)
        })
    }

    getSelectedPresetCode() {
        if (this.hasPresetSelectTarget && this.presetSelectTarget.value !== '') {
            return this.presetSelectTarget.value
        }
        return this.defaultPresetValue || 'custom'
    }

    setPresetSelectValue(code) {
        if (!this.hasPresetSelectTarget) {
            return
        }
        this.presetSelectTarget.value = code
        if (this.presetSelectTarget.tomselect) {
            this.presetSelectTarget.tomselect.setValue(code, true)
        }
    }

    switchPresetToCustom() {
        this.setPresetSelectValue('custom')
        this.syncDetailState('custom')
    }

    syncScopeVisibility() {
        if (this.hasLockedComposanteTarget || !this.hasComposantesContainerTarget || !this.hasComposantesSelectTarget) {
            return
        }

        const checkedScope = this.scopeInputTargets.find((input) => input.checked)
        const isSelected = checkedScope?.value === 'selected'

        this.composantesContainerTarget.classList.toggle('hidden', !isSelected)
        this.composantesSelectTarget.disabled = !isSelected

        if (this.composantesSelectTarget.tomselect) {
            if (isSelected) {
                this.composantesSelectTarget.tomselect.enable()
            } else {
                this.composantesSelectTarget.tomselect.disable()
            }
        }
    }

    syncDetailState(presetCode) {
        const preset = this.presetsValue?.[presetCode]
        const isDetail = preset?.granularity === 'detail'

        if (this.hasDetailNoticeTarget) {
            this.detailNoticeTarget.classList.toggle('hidden', !isDetail)
        }
        if (this.hasColumnsCatalogTarget) {
            this.columnsCatalogTarget.classList.toggle('opacity-50', isDetail)
            this.columnsCatalogTarget.classList.toggle('pointer-events-none', isDetail)
        }
        this.columnInputTargets.forEach((checkbox) => {
            checkbox.disabled = isDetail
        })
        this.groupToggleTargets.forEach((toggle) => {
            toggle.disabled = isDetail
        })
        if (this.hasPresetDescriptionTarget && preset) {
            this.presetDescriptionTarget.textContent = preset.description || ''
        }
        if (this.hasPresetScopeBadgeTarget) {
            const hideBadge = !preset || isDetail || presetCode === 'custom'
            this.presetScopeBadgeTarget.classList.toggle('hidden', hideBadge)
            if (!hideBadge) {
                let label = 'Établissement (tous)'
                if (preset.visibilite === 'admin_ses') {
                    label = 'Réservé SES / Admin'
                } else if (preset.visibilite === 'composante') {
                    label = preset.composanteLabel ? `Composante : ${preset.composanteLabel}` : 'Composante'
                } else if (preset.visibilite === 'personnel') {
                    label = 'Personnel'
                }
                this.presetScopeBadgeTarget.textContent = label
            }
        }
    }

    syncGroupToggles() {
        this.groupToggleTargets.forEach((toggle) => {
            const groupKey = toggle.dataset.group
            const groupCheckboxes = this.columnInputTargets.filter((cb) => cb.dataset.group === groupKey)
            const checkedCount = groupCheckboxes.filter((cb) => cb.checked).length
            toggle.checked = groupCheckboxes.length > 0 && checkedCount === groupCheckboxes.length
            toggle.indeterminate = checkedCount > 0 && checkedCount < groupCheckboxes.length
        })
    }

    syncColumnsMeta() {
        if (!this.hasColumnsCountBadgeTarget) {
            return
        }
        const preset = this.presetsValue?.[this.getSelectedPresetCode()]
        if (preset?.granularity === 'detail') {
            this.columnsCountBadgeTarget.textContent = 'Schéma détaillé fixe'
            return
        }
        const count = this.columnInputTargets.filter((cb) => cb.checked).length
        this.columnsCountBadgeTarget.textContent = `+${count} colonne(s) d'entité`
    }

    syncRowSelectionUi() {
        const count = this.selectedRowIds.size

        if (this.hasSelectAllRowsTarget) {
            const visibleCheckboxes = this.rowCheckboxTargets
            const checkedVisible = visibleCheckboxes.filter((cb) => cb.checked).length
            this.selectAllRowsTarget.checked = visibleCheckboxes.length > 0 && checkedVisible === visibleCheckboxes.length
            this.selectAllRowsTarget.indeterminate = checkedVisible > 0 && checkedVisible < visibleCheckboxes.length
        }

        if (this.hasSelectionBadgeTarget) {
            this.selectionBadgeTarget.classList.toggle('hidden', count === 0)
        }
        if (this.hasSelectionCountTarget) {
            this.selectionCountTarget.textContent = String(count)
        }

        this.downloadLinkLabelTargets.forEach((label) => {
            label.textContent = count > 0
                ? `Télécharger la sélection (${count})`
                : 'Télécharger Excel (.xlsx)'
        })

        this.syncLinks()
    }

    buildQueryString(includeSelectedRows = true) {
        const params = new window.URLSearchParams()
        const presetCode = this.getSelectedPresetCode()
        const preset = this.presetsValue?.[presetCode]
        const isDetail = preset?.granularity === 'detail'

        params.set('preset', presetCode)

        if (this.hasLockedComposanteTarget) {
            params.set('composante', this.lockedComposanteTarget.value)
        } else {
            const checkedScope = this.scopeInputTargets.find((input) => input.checked)
            const scope = checkedScope ? checkedScope.value : 'all'
            params.set('composanteScope', scope)

            if (scope === 'selected' && this.hasComposantesSelectTarget) {
                Array.from(this.composantesSelectTarget.selectedOptions).forEach((option) => {
                    if (option.value !== '') {
                        params.append('composantes[]', option.value)
                    }
                })
            }
        }

        if (this.hasFormationsSelectTarget) {
            Array.from(this.formationsSelectTarget.selectedOptions).forEach((option) => {
                if (option.value !== '') {
                    params.append('formations[]', option.value)
                }
            })
        }

        if (this.hasParcoursSelectTarget) {
            Array.from(this.parcoursSelectTarget.selectedOptions).forEach((option) => {
                if (option.value !== '') {
                    params.append('parcoursIds[]', option.value)
                }
            })
        }

        if (includeSelectedRows && this.selectedRowIds.size > 0) {
            this.selectedRowIds.forEach((id) => {
                params.append('selectedDpeIds[]', id)
            })
        }

        this.filterInputTargets.forEach((el) => {
            if (el.tagName === 'SELECT' && el.multiple) {
                Array.from(el.selectedOptions).forEach((option) => {
                    if (option.value !== '') {
                        params.append(el.name, option.value)
                    }
                })
            } else if (el.value !== '') {
                params.set(el.name, el.value)
            }
        })

        if (this.hasSearchInputTarget && this.searchInputTarget.value.trim() !== '') {
            params.set('search', this.searchInputTarget.value.trim())
        }

        if (this.hasAlternanceInputTarget && this.alternanceInputTarget.checked) {
            params.set('alternanceOnly', '1')
        }

        if (!isDetail && presetCode === 'custom') {
            this.columnInputTargets.forEach((checkbox) => {
                if (checkbox.checked) {
                    params.append('columns[]', checkbox.value)
                }
            })
        }

        return params.toString()
    }

    syncLinks() {
        const downloadQs = this.buildQueryString(true)
        const downloadHref = `${this.downloadUrlValue}${downloadQs ? `?${downloadQs}` : ''}`
        this.downloadLinkTargets.forEach((link) => {
            link.href = downloadHref
        })

        if (this.hasBuilderBaseUrlValue) {
            const builderParams = new window.URLSearchParams()
            const presetCode = this.getSelectedPresetCode()
            const preset = this.presetsValue?.[presetCode]

            if (preset?.modeleId) {
                builderParams.set('modeleId', String(preset.modeleId))
            } else if (presetCode === 'custom') {
                this.columnInputTargets.forEach((checkbox) => {
                    if (checkbox.checked) {
                        builderParams.append('columns[]', checkbox.value)
                    }
                })
            } else if (preset && preset.granularity !== 'detail') {
                builderParams.set('preset', presetCode)
            }

            const qs = builderParams.toString()
            const builderHref = `${this.builderBaseUrlValue}${qs ? `?${qs}` : ''}`
            this.builderLinkTargets.forEach((link) => {
                link.href = builderHref
            })
        }
    }

    clearSelect(select) {
        if (select.tomselect) {
            select.tomselect.clear(true)
            return
        }
        Array.from(select.options).forEach((option) => {
            option.selected = false
        })
        if (!select.multiple) {
            select.value = ''
        }
    }
}
