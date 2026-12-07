import {Controller} from '@hotwired/stimulus'

export default class extends Controller {
    static values = {
        previewUrl: String,
        exportBaseUrl: String,
        lockedComposanteId: Number,
        definitions: Object,
        presetColumns: Object,
        initialSelected: Array,
    }

    static targets = [
        'groupToggle',
        'columnCheckbox',
        'columnItem',
        'selectedList',
        'selectedCount',
        'emptyMessage',
        'tryLink',
        'previewFrame',
        'visibiliteSelect',
        'composanteField',
        'composanteSelect',
        'modeleScopeFilter',
        'modeleSearchFilter',
        'savedModeleCard',
    ]

    connect() {
        this.selectedOrder = Array.isArray(this.initialSelectedValue)
            ? this.initialSelectedValue.filter((key) => Boolean(this.definitionsValue?.[key]))
            : []

        this.syncCheckboxesFromOrder()
        this.renderSelectedList()
        this.syncGroupToggles()
        this.syncTryLink()
        this.syncVisibiliteComposante()
    }

    onVisibiliteChange() {
        this.syncVisibiliteComposante()
    }

    syncVisibiliteComposante() {
        if (!this.hasVisibiliteSelectTarget || !this.hasComposanteFieldTarget) {
            return
        }
        const isComposante = this.visibiliteSelectTarget.value === 'composante'
        this.composanteFieldTarget.classList.toggle('hidden', !isComposante)
        if (this.hasComposanteSelectTarget) {
            this.composanteSelectTarget.required = isComposante
        }
    }

    filterSavedModeles() {
        const scope = this.hasModeleScopeFilterTarget ? this.modeleScopeFilterTarget.value : ''
        const query = this.hasModeleSearchFilterTarget
            ? (this.modeleSearchFilterTarget.value || '').trim().toLowerCase()
            : ''

        this.savedModeleCardTargets.forEach((card) => {
            const cardScope = card.dataset.visibilite || ''
            const cardText = card.dataset.searchText || ''
            const matchesScope = scope === '' || cardScope === scope
            const matchesText = query === '' || cardText.includes(query)
            card.classList.toggle('hidden', !(matchesScope && matchesText))
        })
    }

    applyStarterPreset(event) {
        const code = event.currentTarget.value
        if (!code) {
            return
        }
        const cols = this.presetColumnsValue?.[code]
        if (!Array.isArray(cols)) {
            return
        }

        this.selectedOrder = cols.filter((key) => Boolean(this.definitionsValue?.[key]))
        this.syncCheckboxesFromOrder()
        this.renderSelectedList()
        this.syncGroupToggles()
        this.refreshPreview()
    }

    filterCatalog(event) {
        const query = (event.currentTarget.value || '').trim().toLowerCase()
        this.columnItemTargets.forEach((item) => {
            const text = item.dataset.searchText || ''
            item.classList.toggle('hidden', query !== '' && !text.includes(query))
        })
    }

    onCheckboxChange(event) {
        const checkbox = event.currentTarget
        const key = checkbox.value

        if (checkbox.checked) {
            if (!this.selectedOrder.includes(key)) {
                this.selectedOrder.push(key)
            }
        } else {
            this.selectedOrder = this.selectedOrder.filter((item) => item !== key)
        }

        this.renderSelectedList()
        this.syncGroupToggles()
        this.refreshPreview()
    }

    onGroupToggle(event) {
        const toggle = event.currentTarget
        const groupKey = toggle.dataset.group
        const checked = toggle.checked

        const groupCheckboxes = this.columnCheckboxTargets.filter((cb) => cb.dataset.group === groupKey)
        groupCheckboxes.forEach((cb) => {
            cb.checked = checked
            if (checked) {
                if (!this.selectedOrder.includes(cb.value)) {
                    this.selectedOrder.push(cb.value)
                }
            } else {
                this.selectedOrder = this.selectedOrder.filter((item) => item !== cb.value)
            }
        })

        this.renderSelectedList()
        this.syncGroupToggles()
        this.refreshPreview()
    }

    clearSelection() {
        this.selectedOrder = []
        this.syncCheckboxesFromOrder()
        this.renderSelectedList()
        this.syncGroupToggles()
        this.refreshPreview()
    }

    moveUp(event) {
        const key = event.currentTarget.dataset.key
        const index = this.selectedOrder.indexOf(key)
        if (index <= 0) {
            return
        }

        const updated = [...this.selectedOrder]
        ;[updated[index - 1], updated[index]] = [updated[index], updated[index - 1]]
        this.selectedOrder = updated

        this.renderSelectedList()
        this.refreshPreview()
    }

    moveDown(event) {
        const key = event.currentTarget.dataset.key
        const index = this.selectedOrder.indexOf(key)
        if (index === -1 || index >= this.selectedOrder.length - 1) {
            return
        }

        const updated = [...this.selectedOrder]
        ;[updated[index], updated[index + 1]] = [updated[index + 1], updated[index]]
        this.selectedOrder = updated

        this.renderSelectedList()
        this.refreshPreview()
    }

    removeColumn(event) {
        const key = event.currentTarget.dataset.key
        this.selectedOrder = this.selectedOrder.filter((item) => item !== key)
        this.syncCheckboxesFromOrder()
        this.renderSelectedList()
        this.syncGroupToggles()
        this.refreshPreview()
    }

    syncCheckboxesFromOrder() {
        const selectedSet = new Set(this.selectedOrder)
        this.columnCheckboxTargets.forEach((cb) => {
            cb.checked = selectedSet.has(cb.value)
        })
    }

    syncGroupToggles() {
        this.groupToggleTargets.forEach((toggle) => {
            const groupKey = toggle.dataset.group
            const groupCheckboxes = this.columnCheckboxTargets.filter((cb) => cb.dataset.group === groupKey)
            const checkedCount = groupCheckboxes.filter((cb) => cb.checked).length
            toggle.checked = groupCheckboxes.length > 0 && checkedCount === groupCheckboxes.length
            toggle.indeterminate = checkedCount > 0 && checkedCount < groupCheckboxes.length
        })
    }

    renderSelectedList() {
        if (!this.hasSelectedListTarget) {
            return
        }

        this.selectedListTarget.innerHTML = ''
        if (this.hasSelectedCountTarget) {
            this.selectedCountTarget.textContent = String(this.selectedOrder.length)
        }
        if (this.hasEmptyMessageTarget) {
            this.emptyMessageTarget.classList.toggle('hidden', this.selectedOrder.length > 0)
        }

        this.selectedOrder.forEach((key, index) => {
            const def = this.definitionsValue?.[key]
            if (!def) {
                return
            }

            const row = document.createElement('div')
            row.className = 'flex items-center justify-between gap-2 rounded-lg border border-secondary-200 bg-secondary-50/60 px-2.5 py-1.5 text-xs dark:border-secondary-700 dark:bg-secondary-900/40'

            const hiddenInput = document.createElement('input')
            hiddenInput.type = 'hidden'
            hiddenInput.name = 'columns[]'
            hiddenInput.value = key
            row.appendChild(hiddenInput)

            const info = document.createElement('div')
            info.className = 'min-w-0 flex-1'

            const title = document.createElement('span')
            title.className = 'block truncate font-semibold text-text dark:text-secondary-100'
            title.textContent = `${index + 1}. ${def.label}`

            const meta = document.createElement('span')
            meta.className = 'block truncate font-mono text-[10px] text-secondary-500 dark:text-secondary-400'
            meta.textContent = def.fieldRef

            info.appendChild(title)
            info.appendChild(meta)
            row.appendChild(info)

            const controls = document.createElement('div')
            controls.className = 'flex shrink-0 items-center gap-1'

            const upBtn = this.createIconButton('↑', 'Monter la colonne', 'click->export-v2-builder#moveUp', key, index === 0)
            const downBtn = this.createIconButton('↓', 'Descendre la colonne', 'click->export-v2-builder#moveDown', key, index === this.selectedOrder.length - 1)
            const removeBtn = this.createIconButton('×', 'Retirer la colonne', 'click->export-v2-builder#removeColumn', key, false, true)

            controls.appendChild(upBtn)
            controls.appendChild(downBtn)
            controls.appendChild(removeBtn)
            row.appendChild(controls)

            this.selectedListTarget.appendChild(row)
        })

        this.syncTryLink()
    }

    createIconButton(symbol, ariaLabel, action, key, disabled = false, isDanger = false) {
        const btn = document.createElement('button')
        btn.type = 'button'
        btn.textContent = symbol
        btn.setAttribute('aria-label', ariaLabel)
        btn.dataset.action = action
        btn.dataset.key = key
        btn.disabled = disabled
        btn.className = isDanger
            ? 'inline-flex h-6 w-6 items-center justify-center rounded border border-danger-200 bg-danger-50 text-xs font-bold text-danger-700 hover:bg-danger-100 dark:border-danger-800 dark:bg-danger-900/30 dark:text-danger-300'
            : 'inline-flex h-6 w-6 items-center justify-center rounded border border-secondary-200 bg-surface text-xs font-bold text-secondary-700 hover:bg-secondary-100 disabled:opacity-40 dark:border-secondary-700 dark:text-secondary-200 dark:hover:bg-secondary-800'

        return btn
    }

    syncTryLink() {
        if (!this.hasTryLinkTarget || !this.hasExportBaseUrlValue) {
            return
        }
        const params = new window.URLSearchParams()
        params.set('preset', 'custom')
        this.selectedOrder.forEach((key) => {
            params.append('columns[]', key)
        })
        this.tryLinkTarget.href = `${this.exportBaseUrlValue}?${params.toString()}`
    }

    refreshPreview() {
        if (!this.hasPreviewFrameTarget || !this.hasPreviewUrlValue) {
            return
        }
        const params = new window.URLSearchParams()
        params.set('preset', 'custom')
        params.set('limit', '15')
        params.set('frameId', 'export_v2_builder_preview_frame')
        if (this.hasLockedComposanteIdValue && this.lockedComposanteIdValue > 0) {
            params.set('composante', String(this.lockedComposanteIdValue))
        }
        this.selectedOrder.forEach((key) => {
            params.append('columns[]', key)
        })
        this.previewFrameTarget.src = `${this.previewUrlValue}?${params.toString()}`
    }
}
