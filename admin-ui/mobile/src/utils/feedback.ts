export interface ConfirmOptions {
  title?: string
  content: string
  confirmText?: string
  cancelText?: string
}

export const toast = {
  success(title: string) {
    uni.showToast({ title, icon: 'success', duration: 2000 })
  },
  warning(title: string) {
    uni.showToast({ title, icon: 'none', duration: 2200 })
  },
  error(title: string) {
    uni.showToast({ title, icon: 'none', duration: 2400 })
  },
  info(title: string) {
    uni.showToast({ title, icon: 'none', duration: 2000 })
  },
  loading(title = '加载中...') {
    uni.showLoading({ title, mask: true })
  },
  hide() {
    uni.hideToast()
    uni.hideLoading()
  },
}

export function confirm(options: ConfirmOptions): Promise<boolean> {
  return new Promise((resolve) => {
    uni.showModal({
      title: options.title || '提示',
      content: options.content,
      confirmText: options.confirmText || '确定',
      cancelText: options.cancelText || '取消',
      confirmColor: '#087f70',
      success(res) {
        resolve(Boolean(res.confirm))
      },
      fail() {
        resolve(false)
      },
    })
  })
}
