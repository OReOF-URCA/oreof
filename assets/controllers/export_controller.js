/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/assets/controllers/ec/mutualise_controller.js
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 08/03/2023 09:25
 */

import { Controller } from '@hotwired/stimulus'

export default class extends Controller {
  static values = {
    listUrl: String,
  }

    static targets = [
        'composante',
        'frame',
        'submit',
        'typeDocument',
        'typeDocumentGlobal',
        'generationState',
        'pendingStateTemplate',
        'selectAll',
        'selectionCounter',
    ]

    _boundTables = new WeakSet()

    connect() {
    this.enableSubmit()
        this.element.querySelectorAll('table').forEach((tableEl) => {
            if (tableEl._uxDataTable) {
                this._bindTable(tableEl._uxDataTable)
            }
        })
        this.refreshSelection()
    }

    onDataTableConnect(event) {
        this._bindTable(event?.detail?.table)
        this.refreshSelection()
    }

    _bindTable(table) {
        if (!table || typeof table.on !== 'function' || this._boundTables.has(table)) {
            return
        }

        this._boundTables.add(table)
        table.on('draw.dt', () => this.refreshSelection())
    }

    toggleAll(event) {
        const checked = Boolean(event?.target?.checked)
        this.element.querySelectorAll('.export-dpe-item').forEach((checkbox) => {
            if (!checkbox.disabled) {
                checkbox.checked = checked
            }
        })
        this.refreshSelection()
    }

    refreshSelection() {
        const items = Array.from(this.element.querySelectorAll('.export-dpe-item')).filter((cb) => !cb.disabled)
        const checkedCount = items.filter((cb) => cb.checked).length
        const allChecked = items.length > 0 && checkedCount === items.length

        if (this.hasSelectionCounterTarget) {
            this.selectionCounterTarget.textContent = `${checkedCount} élément${checkedCount > 1 ? 's' : ''} sélectionné${checkedCount > 1 ? 's' : ''}`
        }

        if (this.hasSelectAllTarget) {
            this.selectAllTarget.disabled = items.length === 0
            this.selectAllTarget.checked = allChecked
            this.selectAllTarget.indeterminate = !allChecked && checkedCount > 0
        }
    }

    preventDataTableEnterSubmit(event) {
        const target = event.target
        if (!(target instanceof window.HTMLElement)) {
            return
        }

        if (target.closest('.dt-container')) {
            event.preventDefault()
        }
  }

  refreshFrame () {
    if (!this.hasFrameTarget || !this.hasComposanteTarget) {
      return
    }

    this.resetGenerationState()

    const composante = this.composanteTarget.value
    const url = new window.URL(this.listUrlValue, window.location.origin)
    if (composante) {
      url.searchParams.set('composante', composante)
    }
    this.frameTarget.src = `${url.pathname}${url.search}`
  }

  resetGenerationState () {
    if (!this.hasGenerationStateTarget || !this.hasPendingStateTemplateTarget) {
      return
    }

    this.generationStateTarget.innerHTML = this.pendingStateTemplateTarget.innerHTML
  }

  onTypeGlobalChange () {
    if (!this.hasTypeDocumentGlobalTarget || !this.hasTypeDocumentTarget) {
      return
    }

    if (this.typeDocumentGlobalTarget.value !== '') {
      this.typeDocumentTarget.value = ''
    }
  }

  onTypeDocumentChange () {
    if (!this.hasTypeDocumentGlobalTarget || !this.hasTypeDocumentTarget) {
      return
    }

    if (this.typeDocumentTarget.value !== '') {
      this.typeDocumentGlobalTarget.value = ''
    }
  }

  disableSubmit () {
    if (this.hasSubmitTarget) {
      this.submitTarget.disabled = true
      this.submitTarget.classList.add('opacity-60', 'cursor-not-allowed')
    }
  }

  enableSubmit () {
    if (this.hasSubmitTarget) {
      this.submitTarget.disabled = false
      this.submitTarget.classList.remove('opacity-60', 'cursor-not-allowed')
    }
  }
}
