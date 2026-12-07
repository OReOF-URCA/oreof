/*
 * Copyright (c) 2023. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/assets/controllers/notification_liste_controller.js
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 11/03/2023 12:13
 */

import { Controller } from '@hotwired/stimulus'
import callOut from '../js/callOut'

export default class extends Controller {
    static targets = ['workflowTab', 'workflowPanel', 'transitionRow', 'profilCol', 'emptyRow']

  static values = {
    url: String,
      complementUrl: String,
  }

    switchWorkflow(event) {
        const wfName = event.currentTarget.dataset.workflowName
        if (!wfName) return

        this.workflowTabTargets.forEach((tab) => {
            const isActive = tab.dataset.workflowName === wfName
            tab.classList.toggle('bg-primary', isActive)
            tab.classList.toggle('text-white', isActive)
            tab.classList.toggle('border-primary', isActive)
            tab.classList.toggle('shadow-xs', isActive)

            tab.classList.toggle('bg-white', !isActive)
            tab.classList.toggle('text-secondary-700', !isActive)
            tab.classList.toggle('border-secondary-200', !isActive)

            const badge = tab.querySelector('[data-tab-count]')
            if (badge) {
                badge.classList.toggle('bg-white/20', isActive)
                badge.classList.toggle('text-white', isActive)
                badge.classList.toggle('bg-secondary-100', !isActive)
                badge.classList.toggle('text-secondary-600', !isActive)
            }
        })

        this.workflowPanelTargets.forEach((panel) => {
            panel.classList.toggle('hidden', panel.dataset.workflowName !== wfName)
        })
    }

    filterTransitions(event) {
        const query = (event.target.value || '').trim().toLowerCase()
        const visibleByWf = {}

        this.transitionRowTargets.forEach((row) => {
            const text = row.dataset.searchText || ''
            const visible = query === '' || text.includes(query)
            row.classList.toggle('hidden', !visible)
            const wf = row.dataset.workflowName
            if (wf) {
                visibleByWf[wf] = (visibleByWf[wf] || 0) + (visible ? 1 : 0)
            }
        })

        this.workflowTabTargets.forEach((tab) => {
            const wf = tab.dataset.workflowName
            const badge = tab.querySelector('[data-tab-count]')
            if (badge && wf && wf in visibleByWf) {
                badge.textContent = String(visibleByWf[wf])
            }
        })

        this.emptyRowTargets.forEach((row) => {
            const wf = row.dataset.workflowName
            row.classList.toggle('hidden', !wf || (visibleByWf[wf] ?? 0) > 0)
        })
    }

    toggleMailingOnly(event) {
        const onlyMailing = Boolean(event.target.checked)
        this.profilColTargets.forEach((cell) => {
            const isMailing = cell.dataset.isMailing === '1'
            cell.classList.toggle('hidden', onlyMailing && !isMailing)
        })
    }

    closeOtherDetails(event) {
        const current = event.currentTarget
        if (!current.open) return

        this.element.querySelectorAll('details[open]').forEach((el) => {
            if (el !== current) {
                el.open = false
            }
        })
  }

  async change(event) {
    const body = {
      method: 'POST',
        headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({
        value: event.target.checked,
        idProfil: event.params.profil,
        workflow: event.params.workflow,
      }),
    }

    const input = event.target
    const previous = !input.checked
    input.disabled = true
    try {
      const response = await fetch(this.urlValue, body)
      const data = await response.json()
      if (!response.ok || data !== true) {
        input.checked = previous
        callOut('La préférence n’a pas été enregistrée. La valeur précédente est rétablie.', 'danger')
        return
      }
      callOut('Sauvegarde effectuée', 'success')
    } catch {
      input.checked = previous
      callOut('Impossible de confirmer la sauvegarde. Rechargez les préférences pour vérifier leur état.', 'danger')
    } finally {
      input.disabled = false
    }
  }

    async saveComplement(event) {
        const button = event.currentTarget
        const row = button.closest('[data-complement-row]')
        if (!row || !this.complementUrlValue) return

        const workflow = row.dataset.workflow
        const step = row.dataset.step
        const destinataires = Array.from(row.querySelectorAll('[data-complement-dest]:checked')).map((el) => el.value)
        const copies = Array.from(row.querySelectorAll('[data-complement-copy]:checked')).map((el) => el.value)
        const customDestinataires = row.querySelector('[data-complement-custom-dest]')?.value ?? ''
        const customCopies = row.querySelector('[data-complement-custom-copy]')?.value ?? ''

        button.disabled = true
        try {
            const response = await fetch(this.complementUrlValue, {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    workflow,
                    step,
                    destinataires,
                    copies,
                    customDestinataires,
                    customCopies,
                }),
            })
            const data = await response.json()
            if (!response.ok || data.ok !== true) {
                callOut(data.error || 'Erreur lors de la sauvegarde des destinataires complémentaires.', 'danger')
                return
            }

            const details = row.closest('details')
            const summary = details?.querySelector('[data-complement-summary]')
            if (summary) {
                this.renderComplementSummary(summary, data.destinataires || [], data.copies || [])
            }
            if (details) {
                details.open = false
            }
            callOut('Destinataires et copies enregistrés', 'success')
        } catch {
            callOut('Impossible de sauvegarder les destinataires complémentaires.', 'danger')
        } finally {
            button.disabled = false
        }
    }

    renderComplementSummary(summaryEl, destinataires, copies) {
        summaryEl.replaceChildren()
        const parts = []
        if (destinataires.length > 0) parts.push(`Dest. : ${destinataires.join(', ')}`)
        if (copies.length > 0) parts.push(`Cc : ${copies.join(', ')}`)
        if (parts.length > 0) {
            summaryEl.setAttribute('title', parts.join(' | '))
        } else {
            summaryEl.removeAttribute('title')
        }

        if (destinataires.length === 0 && copies.length === 0) {
            const empty = document.createElement('span')
            empty.className = 'text-secondary-400'
            empty.textContent = 'Aucun'
            summaryEl.appendChild(empty)
            return
        }

        if (destinataires.length > 0) {
            const badge = document.createElement('span')
            badge.className = 'rounded-full bg-primary-100 px-2 py-0.5 text-[10px] font-semibold text-primary-800 dark:bg-primary-950/50 dark:text-primary-300'
            badge.textContent = `${destinataires.length} dest.`
            summaryEl.appendChild(badge)
        }

        if (copies.length > 0) {
            const badge = document.createElement('span')
            badge.className = 'rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-950/50 dark:text-amber-300'
            badge.textContent = `${copies.length} Cc`
            summaryEl.appendChild(badge)
        }
    }
}
