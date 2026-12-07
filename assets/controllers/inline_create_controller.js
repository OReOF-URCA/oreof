// assets/controllers/inline_create_controller.js
import { Controller } from '@hotwired/stimulus'

export default class extends Controller {
  static targets = [
    'select',
    'newInput',
    'toggleButton',
    'externalPanel',
    'externalNotice',
    'nomInput',
    'prenomInput',
    'sendEmailInput',
    'autosaveActions',
    'autosaveSubmitButton',
    'inlineError'
  ]

  static values = {
    domain: {type: String, default: '@univ-reims.fr'},
    isUser: {type: Boolean, default: false},
    createUrl: String,
    csrfToken: String
  }

  connect () {
    this.isAutosaveForm = Boolean(this.element.closest('[data-controller~="autosave"]'))
    this.onAutocompleteConnect = () => {
      this.applyState()
    }
    this.selectTarget.addEventListener('autocomplete:connect', this.onAutocompleteConnect)

    if (this.hasNomInputTarget && this.nomInputTarget.value.trim() !== '') {
      this.nomInputTarget.dataset.userEdited = '1'
    }
    if (this.hasPrenomInputTarget && this.prenomInputTarget.value.trim() !== '') {
      this.prenomInputTarget.dataset.userEdited = '1'
    }

    this.applyState()
    this.updateButtonLabel()
  }

  disconnect () {
    if (this.onAutocompleteConnect) {
      this.selectTarget.removeEventListener('autocomplete:connect', this.onAutocompleteConnect)
    }
  }

  get selectContainer () {
    if (this.selectTarget.tomselect?.wrapper) {
      return this.selectTarget.tomselect.wrapper
    }
    const next = this.selectTarget.nextElementSibling
    if (next && next.classList.contains('ts-wrapper')) {
      return next
    }
    return this.selectTarget
  }

  toggleNewField () {
    this.newInputTarget.classList.toggle('hidden')
    this.clearInlineError()

    if (!this.newInputTarget.classList.contains('hidden')) {
      this.newInputTarget.focus()
      this.evaluateEmailDomain()
    }

    this.applyState()
    this.updateButtonLabel()
  }

  onNewInput() {
    this.clearInlineError()
    this.evaluateEmailDomain()
  }

  onNewChange(event) {
    if (this.isAutosaveForm) {
      event.stopPropagation()
    }
  }

  onNameInput(event) {
    event.currentTarget.dataset.userEdited = '1'
    this.clearInlineError()
  }

  onSubFieldChange(event) {
    if (this.isAutosaveForm) {
      event.stopPropagation()
    }
  }

  onEnterKey(event) {
    if (this.isAutosaveForm) {
      event.preventDefault()
      event.stopPropagation()
      this.submitInlineAutosave()
    }
  }

  evaluateEmailDomain() {
    if (!this.isUserValue || !this.hasExternalPanelTarget) {
      return
    }

    const creating = !this.newInputTarget.classList.contains('hidden')
    const email = this.newInputTarget.value.trim()
    const external = creating && this.isExternalEmail(email)

    this.externalPanelTarget.classList.toggle('hidden', !external)

    if (external) {
      const deduced = this.deduceNameFromEmail(email)
      if (this.hasPrenomInputTarget && (this.prenomInputTarget.dataset.userEdited !== '1' || this.prenomInputTarget.value.trim() === '')) {
        this.prenomInputTarget.value = deduced.prenom
      }
      if (this.hasNomInputTarget && (this.nomInputTarget.dataset.userEdited !== '1' || this.nomInputTarget.value.trim() === '')) {
        this.nomInputTarget.value = deduced.nom
      }
    }

    this.applyExternalFieldsState(creating, external)
  }

  isValidEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)
  }

  normalizeDomain(domain) {
    const trimmed = (domain || '@univ-reims.fr').trim().toLowerCase().replace(/^@+/, '')
    return trimmed ? `@${trimmed}` : '@univ-reims.fr'
  }

  isExternalEmail(email) {
    const normalizedEmail = (email || '').trim().toLowerCase()
    if (!this.isValidEmail(normalizedEmail)) {
      return false
    }

    const atPos = normalizedEmail.lastIndexOf('@')
    if (atPos === -1) {
      return false
    }

    const emailDomain = `@${normalizedEmail.slice(atPos + 1)}`
    return emailDomain !== this.normalizeDomain(this.domainValue)
  }

  deduceNameFromEmail(email) {
    const trimmed = (email || '').trim()
    const atPos = trimmed.indexOf('@')
    let local = atPos !== -1 ? trimmed.slice(0, atPos) : trimmed

    const plusPos = local.indexOf('+')
    if (plusPos !== -1) {
      local = local.slice(0, plusPos)
    }

    let parts = local.split(/[._]+/).map(part => part.trim()).filter(Boolean)
    if (parts.length === 1 && parts[0].includes('-')) {
      parts = parts[0].split(/-+/).map(part => part.trim()).filter(Boolean)
    }

    const cleanParts = parts
        .map(part => part.replace(/\d+$/, '').trim())
        .filter(Boolean)

    if (cleanParts.length >= 2) {
      const rawPrenom = cleanParts[0]
      const rawNom = cleanParts.slice(1).join(' ')
      return {
        nom: rawNom.toUpperCase().slice(0, 50),
        prenom: this.formatPrenom(rawPrenom).slice(0, 50)
      }
    }

    if (cleanParts.length === 1) {
      return {
        nom: cleanParts[0].toUpperCase().slice(0, 50),
        prenom: ''
      }
    }

    return {nom: '', prenom: ''}
  }

  formatPrenom(raw) {
    return raw
        .toLowerCase()
        .split('-')
        .map(segment => segment ? segment.charAt(0).toUpperCase() + segment.slice(1) : '')
        .join('-')
  }

  applyExternalFieldsState(creating, external) {
    const active = creating && external

    if (this.hasNomInputTarget) {
      this.nomInputTarget.disabled = !active
      this.nomInputTarget.required = active
      if (!creating) {
        this.nomInputTarget.value = ''
        delete this.nomInputTarget.dataset.userEdited
      }
    }

    if (this.hasPrenomInputTarget) {
      this.prenomInputTarget.disabled = !active
      this.prenomInputTarget.required = active
      if (!creating) {
        this.prenomInputTarget.value = ''
        delete this.prenomInputTarget.dataset.userEdited
      }
    }

    if (this.hasSendEmailInputTarget) {
      this.sendEmailInputTarget.disabled = !active
      if (!creating) {
        this.sendEmailInputTarget.checked = false
      }
    }
  }

  applyState () {
    const creating = !this.newInputTarget.classList.contains('hidden')

    const originalRequired =
      (this.selectTarget.dataset.inlineCreateOriginalRequired === '1')

    const container = this.selectContainer

    if (creating) {
      // Masquer le select / TomSelect
      container.classList.add('hidden')
      this.selectTarget.classList.add('hidden')

      // Select inoffensif pour la validation HTML5
      this.selectTarget.required = false
      this.selectTarget.disabled = true
      if (this.selectTarget.tomselect) {
        this.selectTarget.tomselect.disable()
      }

      // Input visible -> devient required si c’était requis
      this.newInputTarget.disabled = false
      this.newInputTarget.required = originalRequired
    } else {
      // Mode select
      container.classList.remove('hidden')
      if (!this.selectTarget.tomselect) {
        this.selectTarget.classList.remove('hidden')
      }

      this.selectTarget.disabled = false
      this.selectTarget.required = originalRequired
      if (this.selectTarget.tomselect) {
        this.selectTarget.tomselect.enable()
      }

      // Input caché
      this.newInputTarget.required = false
      this.newInputTarget.disabled = true
      this.newInputTarget.value = ''
    }

    if (this.isUserValue && this.hasExternalPanelTarget) {
      const external = creating && (!this.externalPanelTarget.classList.contains('hidden') || this.isExternalEmail(this.newInputTarget.value))
      if (!creating) {
        this.externalPanelTarget.classList.add('hidden')
      }
      this.applyExternalFieldsState(creating, external)
    }

    if (this.hasAutosaveActionsTarget) {
      this.autosaveActionsTarget.classList.toggle('hidden', !(this.isAutosaveForm && creating))
    }
  }

  updateButtonLabel () {
    const creating = !this.newInputTarget.classList.contains('hidden')
    this.toggleButtonTarget.textContent = creating ? '← Revenir à la liste' : '+ Créer nouveau'
  }

  showInlineError(message) {
    if (!this.hasInlineErrorTarget) {
      return
    }
    this.inlineErrorTarget.textContent = message
    this.inlineErrorTarget.classList.remove('hidden')
  }

  clearInlineError() {
    if (!this.hasInlineErrorTarget) {
      return
    }
    this.inlineErrorTarget.textContent = ''
    this.inlineErrorTarget.classList.add('hidden')
  }

  async submitInlineAutosave() {
    if (!this.createUrlValue) {
      return
    }

    const email = this.newInputTarget.value.trim()
    if (!this.isValidEmail(email)) {
      this.showInlineError('Veuillez saisir une adresse email valide.')
      this.newInputTarget.focus()
      return
    }

    const external = this.isExternalEmail(email)
    const nom = this.hasNomInputTarget ? this.nomInputTarget.value.trim() : ''
    const prenom = this.hasPrenomInputTarget ? this.prenomInputTarget.value.trim() : ''
    const sendAccessEmail = this.hasSendEmailInputTarget ? this.sendEmailInputTarget.checked : false

    if (external && (prenom === '' || nom === '')) {
      this.showInlineError('Le prénom et le nom sont obligatoires pour créer un compte externe.')
      if (prenom === '' && this.hasPrenomInputTarget) {
        this.prenomInputTarget.focus()
      } else if (this.hasNomInputTarget) {
        this.nomInputTarget.focus()
      }
      return
    }

    this.clearInlineError()
    if (this.hasAutosaveSubmitButtonTarget) {
      this.autosaveSubmitButtonTarget.disabled = true
    }

    try {
      const response = await fetch(this.createUrlValue, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json'
        },
        body: JSON.stringify({
          email,
          nom,
          prenom,
          sendAccessEmail,
          _token: this.csrfTokenValue
        })
      })

      const data = await response.json().catch(() => ({}))
      if (!response.ok || !data.id) {
        this.showInlineError(data.message || 'Impossible de créer le compte utilisateur.')
        return
      }

      const idStr = String(data.id)
      const displayLabel = data.display || email

      let option = Array.from(this.selectTarget.options).find(opt => opt.value === idStr)
      if (!option) {
        option = new Option(displayLabel, idStr, true, true)
        this.selectTarget.add(option)
      }

      this.newInputTarget.classList.add('hidden')
      if (this.hasExternalPanelTarget) {
        this.externalPanelTarget.classList.add('hidden')
      }
      this.applyState()
      this.updateButtonLabel()

      this.selectTarget.value = idStr
      if (this.selectTarget.tomselect) {
        this.selectTarget.tomselect.addOption({value: idStr, text: displayLabel})
        this.selectTarget.tomselect.setValue(idStr, true)
      }

      this.selectTarget.dispatchEvent(new Event('change', {bubbles: true}))
    } catch {
      this.showInlineError('Erreur réseau lors de la création du compte.')
    } finally {
      if (this.hasAutosaveSubmitButtonTarget) {
        this.autosaveSubmitButtonTarget.disabled = false
      }
    }
  }
}
