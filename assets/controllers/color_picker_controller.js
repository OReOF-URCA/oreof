import {Controller} from '@hotwired/stimulus'

// Synchronise un sélecteur natif <input type="color"> avec un champ hexadécimal #RRGGBB.
export default class extends Controller {
    static targets = ['swatch', 'hex']
    static values = {
        default: String,
        cssVar: String,
        previewSelector: String
    }

    connect() {
        this.syncFromHex()
    }

    pick() {
        if (!this.hasSwatchTarget || !this.hasHexTarget) return
        const color = this.swatchTarget.value.toUpperCase()
        this.hexTarget.value = color
        this.updatePreview(color)
    }

    type() {
        this.syncFromHex()
    }

    reset(event) {
        if (event) event.preventDefault()
        if (this.hasHexTarget) this.hexTarget.value = ''
        const fallback = this.normalizeHex(this.defaultValue) || '#1E1B4B'
        if (this.hasSwatchTarget) this.swatchTarget.value = fallback
        this.updatePreview(fallback)
    }

    syncFromHex() {
        if (!this.hasHexTarget) return
        const normalized = this.normalizeHex(this.hexTarget.value)
        const fallback = this.normalizeHex(this.defaultValue) || '#1E1B4B'
        const effective = normalized || fallback

        if (this.hasSwatchTarget) {
            this.swatchTarget.value = effective
        }
        this.updatePreview(effective)
    }

    normalizeHex(value) {
        if (typeof value !== 'string') return null
        const trimmed = value.trim().toUpperCase()
        return /^#[0-9A-F]{6}$/.test(trimmed) ? trimmed : null
    }

    updatePreview(color) {
        if (!this.hasCssVarValue || !this.cssVarValue) return
        const target = this.hasPreviewSelectorValue && this.previewSelectorValue
            ? document.querySelector(this.previewSelectorValue)
            : this.element
        if (target) {
            target.style.setProperty(this.cssVarValue, color)
        }
    }
}
