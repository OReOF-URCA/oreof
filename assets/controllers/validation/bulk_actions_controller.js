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
    isProcessing = false
    _cancelRequested = false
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

      if (this.isProcessing || form.dataset.bulkSubmitted === 'true') {
          return
      }
      form.dataset.bulkSubmitted = 'true'

    const formData = new window.FormData(form)
      const rawIds = String(formData.get('ids') ?? '')
      const allIds = rawIds.split(',').map((id) => id.trim()).filter((id) => id !== '')

      if (allIds.length === 0) {
          callOut('Veuillez sélectionner au moins un élément.', 'danger')
          return
      }

      const workflowName = form.dataset.workflowName || ''
      const chunkSize = this._chunkSizeForWorkflow(workflowName)
      const chunks = this._chunkArray(allIds, chunkSize)
      const baseEntries = Array.from(formData.entries())
      const actionUrl = form.action
      const method = (form.method || 'POST').toUpperCase()

      this.isProcessing = true
      this._cancelRequested = false

      const allProcessed = []
      const allRejected = []
      let uploadedRuntime = null
      let failedChunkError = null
      let unprocessedCount = 0

      this._renderProgressModal(allIds.length, chunks.length)

      try {
          for (let chunkIndex = 0; chunkIndex < chunks.length; chunkIndex++) {
              if (this._cancelRequested) {
                  unprocessedCount = chunks.slice(chunkIndex).reduce((sum, chunk) => sum + chunk.length, 0)
                  break
              }

              const chunkIds = chunks[chunkIndex]
              this._updateProgressStatus(chunkIndex + 1, chunks.length)

              const chunkFormData = this._buildChunkFormData(baseEntries, chunkIds, chunkIndex === 0, uploadedRuntime)

              let response
              try {
                  response = await fetch(actionUrl, {
                      method,
                      body: chunkFormData,
                      headers: {
                          'X-Requested-With': 'XMLHttpRequest',
                          Accept: 'application/json',
                      },
                  })
              } catch (networkError) {
                  failedChunkError = networkError?.message || 'Erreur réseau lors du traitement du paquet.'
                  unprocessedCount = chunks.slice(chunkIndex).reduce((sum, chunk) => sum + chunk.length, 0)
                  break
              }

              const contentType = response.headers.get('Content-Type') || ''
              let payload = null
              if (contentType.includes('application/json')) {
                  try {
                      payload = await response.json()
                  } catch {
                      payload = null
                  }
              }

              if (!response.ok || payload === null) {
                  failedChunkError = payload?.message || `Erreur serveur (${response.status} ${response.statusText || 'inconnue'}).`
                  unprocessedCount = chunks.slice(chunkIndex).reduce((sum, chunk) => sum + chunk.length, 0)
                  break
              }

              if (Array.isArray(payload.processed)) {
                  allProcessed.push(...payload.processed)
              }
              if (Array.isArray(payload.rejected)) {
                  allRejected.push(...payload.rejected)
              }
              if (chunkIndex === 0 && payload.uploadedRuntime && typeof payload.uploadedRuntime === 'object') {
                  uploadedRuntime = payload.uploadedRuntime
              }

              this._updateProgressCounters(allProcessed.length, allRejected.length, allIds.length)
          }
      } finally {
          this.isProcessing = false
      }

      this._renderResultModal({
          processed: allProcessed,
          rejected: allRejected,
          unprocessedCount,
          failedChunkError,
          cancelled: this._cancelRequested,
      })

      if (allProcessed.length > 0 || allRejected.length > 0) {
          window.dispatchEvent(new window.CustomEvent('validation:bulk-success', {
              detail: {count: allProcessed.length, rejected: allRejected.length},
          }))
      }
  }

    _chunkSizeForWorkflow(workflowName) {
        switch (workflowName) {
            case 'dpeParcours':
                return 1
            case 'dpeParcoursPublication':
            case 'changeRf':
            case 'fiche':
                return 5
            default:
                return 5
        }
    }

    _chunkArray(items, size) {
        const chunks = []
        for (let i = 0; i < items.length; i += size) {
            chunks.push(items.slice(i, i + size))
        }
        return chunks
    }

    _buildChunkFormData(baseEntries, chunkIds, includeFiles, uploadedRuntime) {
        const data = new window.FormData()

        for (const [key, value] of baseEntries) {
            if (key === 'ids') {
                continue
            }
            if (value instanceof window.File) {
                if (includeFiles && value.name !== '' && value.size > 0) {
                    data.append(key, value)
                }
                continue
            }
            data.append(key, value)
        }

        data.append('ids', chunkIds.join(','))

        if (!includeFiles && uploadedRuntime && Object.keys(uploadedRuntime).length > 0) {
            data.append('_uploadedRuntime', JSON.stringify(uploadedRuntime))
        }

        return data
    }

    _renderProgressModal(totalCount, totalChunks) {
        const titleEl = document.getElementById('modal_title')
        const bodyEl = document.getElementById('modal_body')
        const footerEl = document.getElementById('modal_footer')

        if (titleEl) {
            titleEl.innerHTML = `
        <div class="app-modal-title">Traitement en lot en cours…</div>
        <div class="app-modal-subtitle" id="bulk-progress-subtitle">0 / ${totalCount} élément${totalCount > 1 ? 's' : ''}</div>
      `
        }

        if (bodyEl) {
            bodyEl.innerHTML = `
        <div class="space-y-4">
          <div class="rounded-xl border border-secondary-200 bg-secondary-50/70 p-4 dark:border-secondary-700 dark:bg-secondary-900/40">
            <div class="mb-2 flex items-center justify-between text-sm">
              <span class="font-medium text-secondary-700 dark:text-secondary-200" id="bulk-progress-status">Préparation (paquet 1 / ${totalChunks})…</span>
              <span class="font-semibold text-primary-700 dark:text-primary-300" id="bulk-progress-percent">0%</span>
            </div>
            <div class="h-2.5 w-full overflow-hidden rounded-full bg-secondary-200 dark:bg-secondary-700">
              <div id="bulk-progress-bar" class="h-full rounded-full bg-primary-600 transition-all duration-200" style="width: 0%"></div>
            </div>
            <div class="mt-3 flex flex-wrap gap-4 text-xs text-secondary-600 dark:text-secondary-300">
              <span>Traités : <strong id="bulk-progress-processed" class="text-success-700 dark:text-success-300">0</strong></span>
              <span>Rejetés : <strong id="bulk-progress-rejected" class="text-danger-700 dark:text-danger-300">0</strong></span>
              <span>Restants : <strong id="bulk-progress-remaining">${totalCount}</strong></span>
            </div>
          </div>
          <p class="text-xs text-secondary-500 dark:text-secondary-400">
            Ne fermez pas cette fenêtre pendant le traitement. Les éléments sont enregistrés par petits paquets pour éviter les délais d'attente.
          </p>
        </div>
      `
        }

        if (footerEl) {
            footerEl.innerHTML = `
        <div class="app-modal-footer-actions">
          <button type="button" id="bulk-progress-cancel" class="app-modal-footer-btn app-modal-footer-btn--secondary">
            Interrompre
          </button>
        </div>
      `
            const cancelBtn = document.getElementById('bulk-progress-cancel')
            if (cancelBtn) {
                cancelBtn.addEventListener('click', () => {
                    this._cancelRequested = true
                    cancelBtn.disabled = true
                    cancelBtn.textContent = 'Interruption après le paquet en cours…'
                })
            }
        }
    }

    _updateProgressStatus(chunkNumber, totalChunks) {
        const statusEl = document.getElementById('bulk-progress-status')
        if (statusEl) {
            statusEl.textContent = `Traitement du paquet ${chunkNumber} / ${totalChunks}…`
        }
    }

    _updateProgressCounters(processedCount, rejectedCount, totalCount) {
        const done = processedCount + rejectedCount
        const percent = totalCount > 0 ? Math.min(100, Math.round((done / totalCount) * 100)) : 100
        const remaining = Math.max(0, totalCount - done)

        const subtitleEl = document.getElementById('bulk-progress-subtitle')
        const percentEl = document.getElementById('bulk-progress-percent')
        const barEl = document.getElementById('bulk-progress-bar')
        const processedEl = document.getElementById('bulk-progress-processed')
        const rejectedEl = document.getElementById('bulk-progress-rejected')
        const remainingEl = document.getElementById('bulk-progress-remaining')

        if (subtitleEl) {
            subtitleEl.textContent = `${done} / ${totalCount} élément${totalCount > 1 ? 's' : ''}`
        }
        if (percentEl) {
            percentEl.textContent = `${percent}%`
        }
        if (barEl) {
            barEl.style.width = `${percent}%`
        }
        if (processedEl) {
            processedEl.textContent = String(processedCount)
        }
        if (rejectedEl) {
            rejectedEl.textContent = String(rejectedCount)
        }
        if (remainingEl) {
            remainingEl.textContent = String(remaining)
        }
    }

    _renderResultModal({processed, rejected, unprocessedCount, failedChunkError, cancelled}) {
        const processedCount = processed.length
        const rejectedCount = rejected.length

        let toastType = 'success'
        let toastMessage = `${processedCount} élément(s) traité(s).`

        if (failedChunkError) {
            toastType = 'danger'
            toastMessage = `${processedCount} traité(s), ${rejectedCount} rejeté(s), interruption sur erreur (${unprocessedCount} non traité(s)).`
        } else if (cancelled && unprocessedCount > 0) {
            toastType = 'warning'
            toastMessage = `Traitement interrompu : ${processedCount} traité(s), ${rejectedCount} rejeté(s), ${unprocessedCount} non traité(s).`
        } else if (rejectedCount > 0) {
            toastType = processedCount > 0 ? 'warning' : 'danger'
            toastMessage = `${processedCount} élément(s) traité(s), ${rejectedCount} rejeté(s).`
        }

        callOut(toastMessage, toastType)

        const titleEl = document.getElementById('modal_title')
        const bodyEl = document.getElementById('modal_body')
        const footerEl = document.getElementById('modal_footer')

        if (titleEl) {
            let titleText = 'Traitement en lot terminé'
            if (failedChunkError) {
                titleText = 'Traitement en lot interrompu (erreur)'
            } else if (cancelled && unprocessedCount > 0) {
                titleText = 'Traitement en lot interrompu'
            }

            const subtitleParts = [
                `${processedCount} traité${processedCount > 1 ? 's' : ''}`,
                `${rejectedCount} rejeté${rejectedCount > 1 ? 's' : ''}`,
            ]
            if (unprocessedCount > 0) {
                subtitleParts.push(`${unprocessedCount} non traité${unprocessedCount > 1 ? 's' : ''}`)
            }

            titleEl.innerHTML = `
        <div class="app-modal-title">${this._escapeHtml(titleText)}</div>
        <div class="app-modal-subtitle">${this._escapeHtml(subtitleParts.join(', '))}</div>
      `
        }

        if (bodyEl) {
            const sections = []

            if (failedChunkError) {
                sections.push(`
          <div class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800 dark:border-danger-800 dark:bg-danger-950/30 dark:text-danger-200">
            <p class="font-semibold">Un paquet a échoué : ${this._escapeHtml(failedChunkError)}</p>
            <p class="mt-1 text-xs">${unprocessedCount} élément(s) n'ont pas été traités. Les éléments listés ci-dessous reflètent exactement l'état enregistré en base.</p>
          </div>
        `)
            } else if (cancelled && unprocessedCount > 0) {
                sections.push(`
          <div class="rounded-xl border border-warning-200 bg-warning-50 p-3 text-sm text-warning-800 dark:border-warning-800 dark:bg-warning-950/30 dark:text-warning-200">
            <p class="font-semibold">Traitement interrompu par l'utilisateur.</p>
            <p class="mt-1 text-xs">${unprocessedCount} élément(s) n'ont pas été traités.</p>
          </div>
        `)
            }

            if (processedCount > 0) {
                const itemsHtml = processed
                    .map((item) => `<li class="px-3 py-2">${this._escapeHtml(item.label ?? '')}</li>`)
                    .join('')
                sections.push(`
          <section>
            <h3 class="mb-2 font-semibold text-success-700 dark:text-success-300">Éléments traités (${processedCount})</h3>
            <ul class="max-h-52 divide-y divide-secondary-200 overflow-auto rounded-xl border border-secondary-200 text-sm dark:divide-secondary-700 dark:border-secondary-700">
              ${itemsHtml}
            </ul>
          </section>
        `)
            }

            if (rejectedCount > 0) {
                const itemsHtml = rejected
                    .map((item) => `
            <li class="px-3 py-2">
              <p class="font-medium">${this._escapeHtml(item.label ?? '')}</p>
              <p class="mt-1 text-xs text-danger-700 dark:text-danger-300">${this._escapeHtml(item.message ?? '')}</p>
            </li>
          `)
                    .join('')
                sections.push(`
          <section>
            <h3 class="mb-2 font-semibold text-danger-700 dark:text-danger-300">Éléments non traités (${rejectedCount})</h3>
            <ul class="max-h-64 divide-y divide-danger-200 overflow-auto rounded-xl border border-danger-200 text-sm dark:divide-danger-800 dark:border-danger-800">
              ${itemsHtml}
            </ul>
          </section>
        `)
            }

            bodyEl.innerHTML = `<div class="space-y-4">${sections.join('')}</div>`
    }

        if (footerEl) {
            footerEl.innerHTML = `
        <div class="app-modal-footer-actions">
          <button type="button" class="app-modal-footer-btn app-modal-footer-btn--secondary" data-action="modalturbo#close">Fermer</button>
        </div>
      `
        }
    }

    _escapeHtml(text) {
        const div = document.createElement('div')
        div.textContent = String(text ?? '')
        return div.innerHTML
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

