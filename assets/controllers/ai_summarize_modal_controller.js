import {Controller} from '@hotwired/stimulus'

export default class extends Controller {
    static targets = [
        'backdrop',
        'fieldTitle',
        'limitInfo',
        'htmlWarning',
        'sourceInput',
        'sourceCount',
        'importBtn',
        'instructionsInput',
        'generateBtn',
        'generateLabel',
        'spinner',
        'errorBox',
        'resultSection',
        'previewBox',
        'resultTextarea',
        'resultCount',
        'toggleEditBtn',
        'applyBtn'
    ]

    static values = {
        endpoint: String,
        csrfToken: String
    }

    connect() {
        this.targetElement = null
        this.maxLength = 3000
        this.isHtml = false
        this.fieldLabel = ''
        this.currentFieldContent = ''
        this.isGenerating = false
        this.isEditingHtml = false
    }

    open(event) {
        const detail = event?.detail || {}
        if (!detail.targetElement) return

        this.targetElement = detail.targetElement
        this.maxLength = Number(detail.maxLength) || 3000
        this.isHtml = Boolean(detail.isHtml)
        this.fieldLabel = detail.fieldLabel || ''
        this.currentFieldContent = detail.currentContent || ''
        this.isEditingHtml = false

        this.fieldTitleTarget.textContent = this.fieldLabel !== ''
            ? `Assistant de résumé IA — ${this.fieldLabel}`
            : 'Assistant de résumé IA'

        this.limitInfoTarget.textContent = this.isHtml
            ? `Limite du champ : ${this.maxLength} caractères (balises HTML incluses)`
            : `Limite du champ : ${this.maxLength} caractères`

        if (this.isHtml) {
            this.htmlWarningTarget.classList.remove('hidden')
        } else {
            this.htmlWarningTarget.classList.add('hidden')
        }

        if (this.currentFieldContent !== '') {
            this.importBtnTarget.classList.remove('hidden')
        } else {
            this.importBtnTarget.classList.add('hidden')
        }

        this.sourceInputTarget.value = ''
        this.instructionsInputTarget.value = ''
        this.resultTextareaTarget.value = ''
        this.previewBoxTarget.innerHTML = ''
        this.resultSectionTarget.classList.add('hidden')
        this.applyBtnTarget.disabled = true
        this.generateBtnTarget.disabled = false
        this.hideError()
        this.updateSourceCount()

        this.element.classList.remove('hidden')
        document.documentElement.classList.add('overflow-hidden')
        this.sourceInputTarget.focus()
    }

    close() {
        if (this.element.classList.contains('hidden')) return
        this.element.classList.add('hidden')
        // Ne retire overflow-hidden que si #modal (modalturbo) n'est pas déjà ouvert
        const turboModal = document.getElementById('modal')
        if (!turboModal || turboModal.classList.contains('hidden')) {
            document.documentElement.classList.remove('overflow-hidden')
        }
        if (this.targetElement && typeof this.targetElement.focus === 'function') {
            this.targetElement.focus()
        }
    }

    importCurrent() {
        if (this.currentFieldContent === '') return
        this.sourceInputTarget.value = this.currentFieldContent
        this.updateSourceCount()
        this.sourceInputTarget.focus()
    }

    updateSourceCount() {
        const len = (this.sourceInputTarget.value || '').length
        this.sourceCountTarget.textContent = `${len} caractère${len > 1 ? 's' : ''}`
    }

    updateResultCount() {
        const value = this.resultTextareaTarget.value || ''
        const len = value.length
        const suffix = this.isHtml ? ' (HTML inclus)' : ''
        this.resultCountTarget.textContent = `${len} / ${this.maxLength} caractères${suffix}`

        if (len > this.maxLength) {
            this.resultCountTarget.classList.remove('text-secondary-500', 'dark:text-secondary-400', 'text-warning-600', 'dark:text-warning-400')
            this.resultCountTarget.classList.add('text-danger-600', 'dark:text-danger-400', 'font-bold')
            this.applyBtnTarget.disabled = true
        } else if (len >= this.maxLength * 0.92) {
            this.resultCountTarget.classList.remove('text-secondary-500', 'dark:text-secondary-400', 'text-danger-600', 'dark:text-danger-400', 'font-bold')
            this.resultCountTarget.classList.add('text-warning-600', 'dark:text-warning-400', 'font-semibold')
            this.applyBtnTarget.disabled = len === 0
        } else {
            this.resultCountTarget.classList.remove('text-danger-600', 'dark:text-danger-400', 'text-warning-600', 'dark:text-warning-400', 'font-bold', 'font-semibold')
            this.resultCountTarget.classList.add('text-secondary-500', 'dark:text-secondary-400')
            this.applyBtnTarget.disabled = len === 0
        }

        if (this.isHtml) {
            this.previewBoxTarget.innerHTML = value
        }
    }

    toggleEditHtml() {
        this.isEditingHtml = !this.isEditingHtml
        if (this.isEditingHtml) {
            this.previewBoxTarget.classList.add('hidden')
            this.resultTextareaTarget.classList.remove('hidden')
            this.toggleEditBtnTarget.textContent = 'Voir l\'aperçu'
        } else {
            this.previewBoxTarget.innerHTML = this.resultTextareaTarget.value || ''
            this.previewBoxTarget.classList.remove('hidden')
            this.resultTextareaTarget.classList.add('hidden')
            this.toggleEditBtnTarget.textContent = 'Modifier le HTML'
        }
    }

    async generate() {
        if (this.isGenerating) return

        const text = (this.sourceInputTarget.value || '').trim()
        if (text === '') {
            this.showError('Veuillez saisir ou coller un texte à résumer.')
            this.sourceInputTarget.focus()
            return
        }

        this.hideError()
        this.setLoading(true)

        try {
            const response = await fetch(this.endpointValue, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    _token: this.csrfTokenValue,
                    text,
                    maxLength: this.maxLength,
                    isHtml: this.isHtml,
                    fieldLabel: this.fieldLabel,
                    instructions: (this.instructionsInputTarget.value || '').trim()
                })
            })

            const data = await response.json().catch(() => ({}))
            if (!response.ok) {
                const isApiIssue = response.status === 502 || response.status === 503 || Boolean(data.apiUnavailable)
                this.showError(
                    data.error || 'Une erreur est survenue lors de la génération du résumé.',
                    isApiIssue ? 'warning' : 'danger'
                )
                if (isApiIssue) {
                    this.markApiUnavailable('Service IA indisponible')
                }
                return
            }

            const summary = data.summary || ''
            this.resultTextareaTarget.value = summary
            this.resultSectionTarget.classList.remove('hidden')

            if (this.isHtml) {
                this.isEditingHtml = false
                this.previewBoxTarget.innerHTML = summary
                this.previewBoxTarget.classList.remove('hidden')
                this.resultTextareaTarget.classList.add('hidden')
                this.toggleEditBtnTarget.classList.remove('hidden')
                this.toggleEditBtnTarget.textContent = 'Modifier le HTML'
            } else {
                this.previewBoxTarget.classList.add('hidden')
                this.resultTextareaTarget.classList.remove('hidden')
                this.toggleEditBtnTarget.classList.add('hidden')
            }

            this.updateResultCount()
        } catch {
            this.showError(
                'Le service d\'IA est momentanément injoignable. Vous pouvez saisir ou ajuster votre texte manuellement.',
                'warning'
            )
            this.markApiUnavailable('Service IA indisponible')
        } finally {
            if (!this.apiUnavailable) {
                this.setLoading(false)
            } else {
                this.isGenerating = false
                this.spinnerTarget.classList.add('hidden')
                this.generateLabelTarget.textContent = 'Service IA indisponible'
            }
        }
    }

    apply() {
        if (!this.targetElement) return

        const summary = this.resultTextareaTarget.value || ''
        if (summary === '' || summary.length > this.maxLength) {
            return
        }

        if (this.isHtml && this.targetElement.tagName.toLowerCase() === 'trix-editor') {
            const editor = this.targetElement.editor
            if (!editor) return

            editor.loadHTML(summary)

            // Vérifie la taille réelle après sérialisation par Trix
            const inputId = this.targetElement.getAttribute('input')
            const hiddenInput = inputId ? document.getElementById(inputId) : null
            if (hiddenInput && hiddenInput.value.length > this.maxLength) {
                this.showError(
                    `Après mise en forme par l'éditeur, le texte atteint ${hiddenInput.value.length} caractères HTML (limite : ${this.maxLength}). Raccourcissez légèrement le HTML avant d'appliquer.`
                )
                return
            }

            this.targetElement.dispatchEvent(new Event('trix-change', {bubbles: true}))
            this.targetElement.dispatchEvent(new Event('trix-blur', {bubbles: true}))
        } else {
            this.targetElement.value = summary
            this.targetElement.dispatchEvent(new Event('input', {bubbles: true}))
            this.targetElement.dispatchEvent(new Event('change', {bubbles: true}))
        }

        this.close()
    }

    markApiUnavailable(shortMessage) {
        this.apiUnavailable = true
        this.generateBtnTarget.disabled = true
        window.dispatchEvent(new CustomEvent('ai-summarize:unavailable', {
            detail: {message: shortMessage}
        }))
    }

    setLoading(loading) {
        this.isGenerating = loading
        this.generateBtnTarget.disabled = loading || Boolean(this.apiUnavailable)
        if (loading) {
            this.spinnerTarget.classList.remove('hidden')
            this.generateLabelTarget.textContent = 'Génération en cours…'
        } else {
            this.spinnerTarget.classList.add('hidden')
            this.generateLabelTarget.textContent = 'Générer un résumé adapté'
        }
    }

    showError(message, tone = 'danger') {
        this.errorBoxTarget.textContent = message
        this.errorBoxTarget.classList.remove(
            'hidden',
            'border-danger-300', 'bg-danger-50', 'text-danger-800', 'dark:border-danger-700', 'dark:bg-danger-900/30', 'dark:text-danger-200',
            'border-warning-300', 'bg-warning-50', 'text-warning-800', 'dark:border-warning-700', 'dark:bg-warning-900/30', 'dark:text-warning-200'
        )
        if (tone === 'warning') {
            this.errorBoxTarget.classList.add('border-warning-300', 'bg-warning-50', 'text-warning-800', 'dark:border-warning-700', 'dark:bg-warning-900/30', 'dark:text-warning-200')
        } else {
            this.errorBoxTarget.classList.add('border-danger-300', 'bg-danger-50', 'text-danger-800', 'dark:border-danger-700', 'dark:bg-danger-900/30', 'dark:text-danger-200')
        }
    }

    hideError() {
        this.errorBoxTarget.textContent = ''
        this.errorBoxTarget.classList.add('hidden')
    }
}
