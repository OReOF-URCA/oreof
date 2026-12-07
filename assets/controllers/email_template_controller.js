/*
 * Copyright (c) 2025. | David Annebicque | ORéOF  - All Rights Reserved
 * @file /Users/davidannebicque/Sites/oreof/assets/controllers/email_template_controller.js
 * @author davidannebicque
 * @project oreof
 * @lastUpdate 11/10/2025 19:00
 */

import { Controller } from '@hotwired/stimulus'
import callOut from '../js/callOut'

function debounce(fn, delay = 300) {
  let t
  return (...args) => {
    clearTimeout(t)
    t = setTimeout(() => fn(...args), delay)
  }
}

export default class extends Controller {
  static targets = [
      'subject',
      'subjectParcours',
      'subjectParcoursDefaut',
      'bodyHtml',
      'bodyText',
      'inAppTitle',
      'inAppBody',
      'useBaseLayout',
      'hasParcours',
      'previewSubject',
      'previewIframe',
      'previewText',
      'previewError',
      'previewWarnings',
      'testFeedback',
      'workflow',
      'variableChip',
      'templateRow',
  ]

    static values = {
        previewUrl: {type: String, default: '/administration/config/email/preview/render'},
        defaultUrl: {type: String, default: '/administration/config/email/default-template'},
        sendTestUrl: {type: String, default: '/administration/config/email/send-test'},
  }

  connect () {
      this.activeField = this.hasBodyHtmlTarget ? this.bodyHtmlTarget : null

      if (!this.hasSubjectTarget && !this.hasBodyHtmlTarget) {
          return
      }

      this.updatePreview = debounce(this.updatePreview.bind(this), 280);

      [
          'subject',
          'subjectParcours',
          'subjectParcoursDefaut',
          'bodyHtml',
          'bodyText',
          'inAppTitle',
          'inAppBody',
          'useBaseLayout',
          'hasParcours',
          'workflow',
      ].forEach((t) => {
          const cap = t.charAt(0).toUpperCase() + t.slice(1)
          if (this[`has${cap}Target`]) {
              this[`${t}Target`].addEventListener('input', this.updatePreview)
              this[`${t}Target`].addEventListener('change', this.updatePreview)
          }
    })

    this.updatePreview()
  }

    rememberActiveField(e) {
        if (e.currentTarget) {
            this.activeField = e.currentTarget
    }
  }

  insertToken (e) {
    const token = e.currentTarget.dataset.tokenValue
      if (!token) return

      const target = this.activeField && document.body.contains(this.activeField)
          ? this.activeField
          : (this.hasBodyHtmlTarget ? this.bodyHtmlTarget : null)

      if (!target) return

      const start = target.selectionStart ?? target.value.length
      const end = target.selectionEnd ?? target.value.length
      target.value = target.value.slice(0, start) + token + target.value.slice(end)
      target.focus()
      target.selectionStart = target.selectionEnd = start + token.length
      this.updatePreview()
  }

    formatHtml(e) {
        if (!this.hasBodyHtmlTarget) return
        const tag = e.currentTarget.dataset.tag
        if (!tag) return

    const ta = this.bodyHtmlTarget
    const start = ta.selectionStart ?? ta.value.length
    const end = ta.selectionEnd ?? ta.value.length
        const selected = ta.value.slice(start, end) || 'texte'

        let snippet
        switch (tag) {
            case 'br':
                snippet = '<br>\n'
                break
            case 'ul':
                snippet = `<ul>\n  <li>${selected}</li>\n</ul>`
                break
            case 'a':
                snippet = `<a href="{{ context.url }}">${selected === 'texte' ? 'Accéder à ORéOF' : selected}</a>`
                break
            default:
                snippet = `<${tag}>${selected}</${tag}>`
                break
        }

        ta.value = ta.value.slice(0, start) + snippet + ta.value.slice(end)
    ta.focus()
        ta.selectionStart = ta.selectionEnd = start + snippet.length
        this.updatePreview()
    }

    filterVariables(e) {
        const query = (e.target.value || '').trim().toLowerCase()
        this.variableChipTargets.forEach((chip) => {
            const search = chip.dataset.variableSearch || ''
            chip.classList.toggle('hidden', query !== '' && !search.includes(query))
        })
    }

    filterTemplates(e) {
        const query = (e.target.value || '').trim().toLowerCase()
        this.templateRowTargets.forEach((row) => {
            const search = row.dataset.searchText || ''
            row.classList.toggle('hidden', query !== '' && !search.includes(query))
        })
    }

    async loadDefaultTemplate() {
        const workflow = this.hasWorkflowTarget ? this.workflowTarget.value : ''
        if (!workflow) {
            callOut('Sélectionnez d’abord une clé fonctionnelle.', 'warning')
            return
        }

        const hasExistingContent = this.hasBodyHtmlTarget && this.bodyHtmlTarget.value.trim() !== ''
        if (hasExistingContent && !window.confirm('Remplacer le sujet et le corps HTML actuels par le modèle par défaut ?')) {
            return
        }

        try {
            const url = `${this.defaultUrlValue}?workflow=${encodeURIComponent(workflow)}`
            const res = await fetch(url)
            const data = await res.json().catch(() => null)
            if (!res.ok || !data) {
                throw new Error(data?.error || 'Impossible de charger le modèle par défaut.')
            }

            if (this.hasSubjectTarget && data.subject) {
                this.subjectTarget.value = data.subject
            }
            if (this.hasSubjectParcoursTarget && data.subjectParcours && this.subjectParcoursTarget.value.trim() === '') {
                this.subjectParcoursTarget.value = data.subjectParcours
            }
            if (this.hasSubjectParcoursDefautTarget && data.subjectParcoursDefaut && this.subjectParcoursDefautTarget.value.trim() === '') {
                this.subjectParcoursDefautTarget.value = data.subjectParcoursDefaut
            }
            if (this.hasBodyHtmlTarget && data.bodyHtml) {
                this.bodyHtmlTarget.value = data.bodyHtml
            }

            callOut(`Modèle par défaut chargé (${data.source || 'default'}).`, 'success')
            this.updatePreview()
        } catch (err) {
            callOut(err instanceof Error ? err.message : String(err), 'danger')
        }
    }

    buildPreviewFormData() {
        const payload = new FormData()
        payload.set('subject', this.hasSubjectTarget ? this.subjectTarget.value : '')
        payload.set('subjectParcours', this.hasSubjectParcoursTarget ? this.subjectParcoursTarget.value : '')
        payload.set('subjectParcoursDefaut', this.hasSubjectParcoursDefautTarget ? this.subjectParcoursDefautTarget.value : '')
        payload.set('bodyHtml', this.hasBodyHtmlTarget ? this.bodyHtmlTarget.value : '')
        payload.set('bodyText', this.hasBodyTextTarget ? this.bodyTextTarget.value : '')
        payload.set('inAppTitle', this.hasInAppTitleTarget ? this.inAppTitleTarget.value : '')
        payload.set('inAppBody', this.hasInAppBodyTarget ? this.inAppBodyTarget.value : '')
        payload.set('useBaseLayout', this.hasUseBaseLayoutTarget ? (this.useBaseLayoutTarget.checked ? '1' : '0') : '1')
        payload.set('workflow', this.hasWorkflowTarget && this.workflowTarget.value ? this.workflowTarget.value : 'preview.workflow')
        payload.set('hasParcours', this.hasHasParcoursTarget ? this.hasParcoursTarget.value : '')
        payload.set('subjectVariant', 'auto')
        return payload
  }

  async updatePreview () {
      const payload = this.buildPreviewFormData()

    try {
        const res = await fetch(this.previewUrlValue, {method: 'POST', body: payload})
        const data = await res.json().catch(() => null)
        if (!res.ok) {
            throw new Error(data?.error || ('Preview HTTP ' + res.status))
        }

        if (this.hasPreviewErrorTarget) {
            this.previewErrorTarget.classList.add('hidden')
            this.previewErrorTarget.textContent = ''
        }

        const warnings = Array.isArray(data?.warnings) ? data.warnings : []
        if (this.hasPreviewWarningsTarget) {
            if (warnings.length > 0) {
                this.previewWarningsTarget.classList.remove('hidden')
                this.previewWarningsTarget.textContent = warnings.join(' ')
            } else {
                this.previewWarningsTarget.classList.add('hidden')
                this.previewWarningsTarget.textContent = ''
            }
        }

        if (this.hasPreviewSubjectTarget) {
            this.previewSubjectTarget.textContent = data?.subject ?? ''
        }
        if (this.hasPreviewIframeTarget) {
            const htmlContent = data?.html ?? ''
            if (this.previewIframeTarget.tagName === 'IFRAME') {
                this.previewIframeTarget.srcdoc = `<!doctype html><html lang="fr"><head><meta charset="utf-8"><style>body{margin:14px;font-family:system-ui,-apple-system,sans-serif;font-size:14px;color:#1f2937;background:#fff;}</style></head><body>${htmlContent}</body></html>`
            } else {
                this.previewIframeTarget.innerHTML = htmlContent
            }
        }
        if (this.hasPreviewTextTarget) {
            this.previewTextTarget.textContent = data?.text ?? ''
        }
    } catch (e) {
        const msg = e instanceof Error ? e.message : String(e)
        if (this.hasPreviewErrorTarget) {
            this.previewErrorTarget.classList.remove('hidden')
            this.previewErrorTarget.textContent = `Erreur Twig / sandbox : ${msg}`
        }
        if (this.hasPreviewWarningsTarget) {
            this.previewWarningsTarget.classList.add('hidden')
            this.previewWarningsTarget.textContent = ''
        }
        if (this.hasPreviewSubjectTarget) {
            this.previewSubjectTarget.textContent = 'Erreur de preview'
        }
        if (this.hasPreviewIframeTarget) {
            if (this.previewIframeTarget.tagName === 'IFRAME') {
                this.previewIframeTarget.srcdoc = ''
            } else {
                this.previewIframeTarget.textContent = ''
            }
        }
        if (this.hasPreviewTextTarget) {
            this.previewTextTarget.textContent = msg
        }
    }
  }

    async sendTestEmail(e) {
        const btn = e.currentTarget
        btn.disabled = true
        const payload = this.buildPreviewFormData()

        try {
            const res = await fetch(this.sendTestUrlValue, {method: 'POST', body: payload})
            const data = await res.json().catch(() => null)
            if (!res.ok || data?.ok !== true) {
                throw new Error(data?.error || 'Impossible d’envoyer le mail de test.')
            }

            const msg = `Mail de test envoyé à ${data.recipient}.`
            this.showTestFeedback(msg, true)
            callOut(msg, 'success')
        } catch (err) {
            const msg = err instanceof Error ? err.message : String(err)
            this.showTestFeedback(msg, false)
            callOut(msg, 'danger')
        } finally {
            btn.disabled = false
    }
  }

    showTestFeedback(message, success) {
        if (!this.hasTestFeedbackTarget) return
        this.testFeedbackTarget.textContent = message
        this.testFeedbackTarget.className = success
            ? 'rounded-xl border border-emerald-300 bg-emerald-50 p-3 text-xs text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200'
            : 'rounded-xl border border-danger-300 bg-danger-50 p-3 text-xs text-danger-800 dark:border-danger-800 dark:bg-danger-950/40 dark:text-danger-200'
    }
}
