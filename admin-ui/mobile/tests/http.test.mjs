import assert from 'node:assert/strict'
import { existsSync, readdirSync, readFileSync } from 'node:fs'
import { join, relative } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'
import { createClient } from '../src/http/client.ts'
import { ApiError, unwrapResponse } from '../src/http/protocol.ts'

const MOBILE_ROOT = fileURLToPath(new URL('../', import.meta.url))

function collectFiles(dir, result = []) {
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const fullPath = join(dir, entry.name)
    if (entry.isDirectory()) {
      collectFiles(fullPath, result)
    } else {
      result.push(fullPath)
    }
  }
  return result
}

export function validateUniAppXArchitecture({
  manifest,
  pagesConfig,
  packageJson,
  viteConfigText,
  srcFiles,
  styleFiles,
  existingFiles,
}) {
  const errors = []

  const uniAppX = manifest?.['uni-app-x']
  if (!uniAppX || typeof uniAppX !== 'object' || uniAppX.vapor !== true) {
    errors.push('src/manifest.json 必须包含 "uni-app-x": { "vapor": true }')
  }

  const vueFiles = srcFiles.filter((file) => file.endsWith('.vue'))
  if (vueFiles.length > 0) {
    errors.push(`检测到残留的 .vue 文件，uni-app x 架构仅允许 .uvue: ${vueFiles.join(', ')}`)
  }

  const registeredPages = [
    ...(Array.isArray(pagesConfig?.pages) ? pagesConfig.pages.map((p) => p.path) : []),
    ...(Array.isArray(pagesConfig?.subPackages)
      ? pagesConfig.subPackages.flatMap((sub) =>
          (Array.isArray(sub.pages) ? sub.pages : []).map((p) => `${sub.root}/${p.path}`)
        )
      : []),
  ]
  if (registeredPages.length === 0) {
    errors.push('src/pages.json 未注册任何页面')
  }
  for (const pagePath of registeredPages) {
    const expectedUvue = `src/${pagePath}.uvue`
    if (!existingFiles.has(expectedUvue)) {
      errors.push(`页面 ${pagePath} 缺少对应的 .uvue 文件 (${expectedUvue})`)
    }
  }

  const pkgText = JSON.stringify(packageJson || {})
  if (/unibest|@wot-ui\/ui/i.test(pkgText) || /unibest|@wot-ui\/ui/i.test(viteConfigText || '')) {
    errors.push('package.json 或 vite.config.ts 存在 unibest / @wot-ui/ui 残留依赖')
  }

  for (const { path, content } of styleFiles) {
    if (/display\s*:\s*grid/i.test(content)) {
      errors.push(`${path} 包含 UCSS 不支持的 display: grid`)
    }
    if (/unibest|@wot-ui\/ui/i.test(content)) {
      errors.push(`${path} 存在 unibest / @wot-ui/ui 残留引用`)
    }
  }

  if (errors.length > 0) {
    throw new Error(errors.join('\n'))
  }
}

test('unwrap HwAdmin success and list/total pagination without renaming fields', () => {
  const data = { list: [{ id: 7 }], total: 1 }
  assert.deepEqual(unwrapResponse(200, { code: 1, msg: 'ok', data, time: 1 }), data)
})

test('business failures, forbidden, malformed payloads and HTTP errors reject', () => {
  for (const [status, body, code] of [
    [200, { code: 0, msg: '密码错误' }, 0],
    [200, { code: 403, msg: '无权限' }, 403],
    [403, {}, 403],
    [500, { code: 1, data: 'invalid' }, 0],
    [200, '<html>', 0],
  ]) {
    assert.throws(
      () => unwrapResponse(status, body),
      (error) => error instanceof ApiError && error.code === code
    )
  }
})

function harness(statusCode = 200, data = { code: 1, data: null }) {
  const calls = []
  let expired = 0
  const request = createClient({
    baseURL: () => 'https://example.com/api',
    token: () => 'member-token',
    unauthorized: () => expired++,
    transport: (options) => {
      calls.push(options)
      options.success({ statusCode, data })
    },
  })
  return { request, calls, expired: () => expired }
}

test('authenticated requests add bearer token; public login never carries it', async () => {
  const h = harness()
  await h.request({ path: '/user/info' })
  await h.request({ path: '/user/login', method: 'POST', authenticated: false })
  assert.equal(h.calls[0].url, 'https://example.com/api/user/info')
  assert.equal(h.calls[0].header.Authorization, 'Bearer member-token')
  assert.equal(h.calls[1].header.Authorization, undefined)
})

test('both HTTP and business 401 invalidate sessions; login rejection does not', async () => {
  for (const [status, data] of [
    [401, {}],
    [200, { code: 401, msg: 'expired' }],
  ]) {
    const h = harness(status, data)
    await assert.rejects(h.request({ path: '/user/info' }), { code: 401 })
    assert.equal(h.expired(), 1)
    await assert.rejects(h.request({ path: '/user/login', authenticated: false }))
    assert.equal(h.expired(), 1)
  }
})

test('external and protocol-relative URLs cannot receive member tokens', async () => {
  const h = harness()
  for (const path of ['https://other.example/api', '//other.example/api', '/../adminapi']) {
    await assert.rejects(h.request({ path }), { code: 0 })
  }
  assert.equal(h.calls.length, 0)
})

test('transport failures reject with a network error', async () => {
  const request = createClient({
    baseURL: () => '/api',
    token: () => '',
    unauthorized() {},
    transport: (options) => options.fail(),
  })
  await assert.rejects(request({ path: '/index/ping' }), (error) => error.status === 0)
})

test('uni-app x (Vapor) static architecture contract passes on mobile workspace', () => {
  const manifest = JSON.parse(readFileSync(join(MOBILE_ROOT, 'src/manifest.json'), 'utf8'))
  const pagesConfig = JSON.parse(readFileSync(join(MOBILE_ROOT, 'src/pages.json'), 'utf8'))
  const packageJson = JSON.parse(readFileSync(join(MOBILE_ROOT, 'package.json'), 'utf8'))
  const viteConfigText = readFileSync(join(MOBILE_ROOT, 'vite.config.ts'), 'utf8')
  const srcRoot = join(MOBILE_ROOT, 'src')
  const allSrcFiles = collectFiles(srcRoot).map((f) => relative(MOBILE_ROOT, f).replace(/\\/g, '/'))
  const existingFiles = new Set(allSrcFiles)
  const styleFiles = allSrcFiles
    .filter((f) => f.endsWith('.scss') || f.endsWith('.css') || f.endsWith('.uvue'))
    .map((f) => ({ path: f, content: readFileSync(join(MOBILE_ROOT, f), 'utf8') }))

  assert.doesNotThrow(() =>
    validateUniAppXArchitecture({
      manifest,
      pagesConfig,
      packageJson,
      viteConfigText,
      srcFiles: allSrcFiles,
      styleFiles,
      existingFiles,
    })
  )

  for (const legacyFile of [
    'LICENSE.unibest',
    'manifest.config.ts',
    'pages.config.ts',
    'uno.config.ts',
    'scripts/prepare-config.mjs',
    'src/theme.ts',
  ]) {
    assert.equal(existsSync(join(MOBILE_ROOT, legacyFile)), false, `旧文件不应存在: ${legacyFile}`)
  }
})

test('uni-app x static validator rejects .vue pages, missing uni-app-x, grid styles and legacy deps', () => {
  const baseInput = {
    manifest: { 'uni-app-x': { vapor: true } },
    pagesConfig: { pages: [{ path: 'pages/index/index' }], subPackages: [] },
    packageJson: { dependencies: { '@dcloudio/uni-app': '3.0.0' } },
    viteConfigText: 'export default {}',
    srcFiles: ['src/pages/index/index.uvue'],
    styleFiles: [{ path: 'src/styles/common.scss', content: '.page { display: flex; }' }],
    existingFiles: new Set(['src/pages/index/index.uvue']),
  }

  assert.throws(
    () =>
      validateUniAppXArchitecture({
        ...baseInput,
        manifest: { vueVersion: '3' },
      }),
    /uni-app-x/
  )

  assert.throws(
    () =>
      validateUniAppXArchitecture({
        ...baseInput,
        srcFiles: [...baseInput.srcFiles, 'src/pages/legacy/index.vue'],
      }),
    /\.vue/
  )

  assert.throws(
    () =>
      validateUniAppXArchitecture({
        ...baseInput,
        styleFiles: [{ path: 'src/styles/bad.scss', content: '.grid { display: grid; }' }],
      }),
    /display: grid/
  )

  assert.throws(
    () =>
      validateUniAppXArchitecture({
        ...baseInput,
        packageJson: { dependencies: { '@wot-ui/ui': '2.4.0' } },
      }),
    /@wot-ui\/ui/
  )
})
