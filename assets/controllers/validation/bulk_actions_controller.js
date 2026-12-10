/*
 * Copyright (c) 2026. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/oreofv2/assets/controllers/validation/bulk_actions_controller.js
 * @author davidannebicque
 * @project oreofv2
 * @lastUpdate 22/05/2026 22:08
 */

import { Controller } from '@hotwired/stimulus'
import callOut from '../../js/callOut'

export default class extends Controller {
  static values = {
    selectionClass: {
      type: String,
      default: '.check-all',
    },
  }

    static targets = ['counter', 'actions', 'trigger', 'recap', 'selectAll']

  currentActionLabel = 'Action en lot'
    _boundTables = new WeakSet()

  connect () {
      this.element.querySelectorAll('table').forEach((tableEl) => {
          if (tableEl._uxDataTable) {
              this._bindTable(tableEl._uxDataTable)
          }
      })
      this.refresh()
  }

    onDataTableConnect(event) {
        this._bindTable(event?.detail?.table)
        this.refresh()
    }

    _bindTable(table) {
        if (!table || typeof table.on !== 'function' || this._boundTables.has(table)) {
            return
        }

        this._boundTables.add(table)
        table.on('draw.dt', () => this.refresh())
    }

    toggleAll(event) {
        const checked = Boolean(event?.target?.checked)
        this.element.querySelectorAll(this.selectionClassValue).forEach((checkbox) => {
            if (!checkbox.disabled) {
                checkbox.checked = checked
            }
        })
    this.refresh()
  }

  refresh () {
    const selected = this._selectedValues()
    const selectedCount = selected.length

    if (this.hasCounterTarget) {
      this.counterTarget.innerText = `${selectedCount} élément${selectedCount > 1 ? 's' : ''} selectionné${selectedCount > 1 ? 's' : ''}`
    }

      if (this.hasSelectAllTarget) {
          const items = Array.from(this.element.querySelectorAll(this.selectionClassValue)).filter((cb) => !cb.disabled)
          const allChecked = items.length > 0 && items.every((cb) => cb.checked)
          this.selectAllTarget.disabled = items.length === 0
          this.selectAllTarget.checked = allChecked
          this.selectAllTarget.indeterminate = !allChecked && selectedCount > 0
      }

    if (this.hasTriggerTarget) {
      this.triggerTargets.forEach((button) => {
        this._setTriggerState(button, selectedCount > 0)
      })
    }
  }

  async open (event) {
    event.preventDefault()

    const selected = this._selectedValues()
    if (selected.length === 0) {
      callOut('Veuillez sélectionner au moins un élément.', 'danger')
      window.dispatchEvent(new Event('modal:close'))
      this.refresh()
      return
    }

    const url = event.params.url
    if (!url) {
      callOut('Action indisponible.', 'danger')
      return
    }

    this.currentActionLabel = event.params.label || 'Action en lot'
    const body = new URLSearchParams()
    selected.forEach((id) => body.append('ids[]', id))

    this._clearRecap()

    const response = await fetch(`${url}?${body.toString()}`, {
      headers: {
        Accept: 'text/vnd.turbo-stream.html',
      },
    })

    if (!response.ok) {
      callOut('Impossible de charger la modal de traitement en lot.', 'danger')
      window.dispatchEvent(new Event('modal:close'))
      return
    }

    const stream = await response.text()
    this._renderTurboStream(stream)
  }

  async submit (event) {
    const form = event.target
    if (!(form instanceof window.HTMLFormElement)) {
      return
    }

    if (form.dataset.bulkAction !== 'true') {
      return
    }

    event.preventDefault()

    const formData = new window.FormData(form)
    const response = await fetch(form.action, {
      method: (form.method || 'POST').toUpperCase(),
      body: formData,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        Accept: 'text/vnd.turbo-stream.html',
      },
    })

    const stream = await response.text()
    if (!response.ok && stream.trim() === '') {
      callOut('Une erreur est survenue lors du traitement en lot.', 'danger')
      return
    }

    this._renderTurboStream(stream)
  }

  onBulkSuccess (event) {
    const count = Number(event?.detail?.count ?? 0)
    const rejected = Number(event?.detail?.rejected ?? 0)
    const message = rejected > 0
      ? `${this.currentActionLabel} : ${count} traité${count > 1 ? 's' : ''}, ${rejected} rejeté${rejected > 1 ? 's' : ''}.`
      : `${this.currentActionLabel} exécutée sur ${count} élément${count > 1 ? 's' : ''}.`
    this._showRecap(message)
    this._clearSelection()
    this.refresh()
  }

  _selectedValues () {
    return Array.from(this.element.querySelectorAll(`${this.selectionClassValue}:checked`)).map((checkbox) => checkbox.value)
  }

  _clearSelection () {
    this.element.querySelectorAll(this.selectionClassValue).forEach((checkbox) => {
      checkbox.checked = false
    })

      if (this.hasSelectAllTarget) {
          this.selectAllTarget.checked = false
          this.selectAllTarget.indeterminate = false
      }

    const allCheckbox = this.element.querySelector('#validation-dpe-all')
    if (allCheckbox) {
      allCheckbox.checked = false
    }
  }

  _showRecap (message) {
    if (!this.hasRecapTarget) {
      return
    }

    this.recapTarget.innerText = message
    this.recapTarget.classList.remove('hidden')
  }

  _clearRecap () {
    if (!this.hasRecapTarget) {
      return
    }

    this.recapTarget.innerText = ''
    this.recapTarget.classList.add('hidden')
  }

  _renderTurboStream (streamMarkup) {
    if (window.Turbo && typeof window.Turbo.renderStreamMessage === 'function') {
      window.Turbo.renderStreamMessage(streamMarkup)
      return
    }

    callOut('La réponse Turbo n\'a pas pu être rendue.', 'warning')
  }

  _setTriggerState (button, isEnabled) {
    button.classList.toggle('pointer-events-none', !isEnabled)
    button.classList.toggle('opacity-50', !isEnabled)
    button.classList.toggle('saturate-50', !isEnabled)
    button.setAttribute('aria-disabled', isEnabled ? 'false' : 'true')

    if (button instanceof window.HTMLButtonElement) {
      button.disabled = !isEnabled
    }
  }
}

