import type HwButton from '@/components/hw-button/hw-button.uvue'
import type HwField from '@/components/hw-field/hw-field.uvue'
import type HwPopup from '@/components/hw-popup/hw-popup.uvue'
import type HwTag from '@/components/hw-tag/hw-tag.uvue'

declare module 'vue' {
  export interface GlobalComponents {
    HwButton: typeof HwButton
    HwField: typeof HwField
    HwPopup: typeof HwPopup
    HwTag: typeof HwTag
  }
}

export {}
