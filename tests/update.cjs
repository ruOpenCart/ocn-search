// Run with update.ps1 on an isolated shop. Only the candidate HTTP responses are simulated.
const assert = require('node:assert/strict')
const {execFileSync} = require('node:child_process')
const {createHash} = require('node:crypto')
const fs = require('node:fs')
const path = require('node:path')
const {chromium} = require('playwright')

const from = process.argv[2]
const published = {
  '1.0.1': 'd2705c9fa6e689eac45e1f41b38cfdd54e4c86ea441d63aed785af67fe491b18',
  '1.0.2': '7fa1023b903b9f9bdf93b932157ea08382e52954453fcbc987c9cf610ff9fef6',
  '1.0.3': 'd59b4e133fe7a5234cdf118b3f9332acd0f1ef690e9844a61fc6fc6bf8037b8f'
}
const {OCN_PROJECT: project, OCN_TARGET: profile, OCN_HTTP_PORT: port, OCN_DB_PORT: dbPort} = process.env
assert(published[from] && /^ocn-search-243[3-8]0-[a-f0-9]+$/.test(project))
assert(/^243[3-8]0$/.test(port) && Number(dbPort) === Number(port) + 1)
const base = 'http://localhost:' + port + '/'
const root = path.resolve(__dirname, '../../re/build', project, 'upload')
const code = 'ocn_search'
const search = 'extension/ocn_search/other/search'
const center = 'extension/ocn_updater/other/updater'
const targetVersion = from === '1.0.3' ? '1.1.0' : '1.0.3'
const candidate = path.resolve(__dirname, '../dist', targetVersion, 'ocn_search.ocmod.zip')
const source = from === '1.0.3'
  ? path.resolve(__dirname, '../dist/1.0.3/ocn_search.ocmod.zip')
  : path.resolve(__dirname, '../dist/acceptance-1.0.3', from, 'ocn_search.ocmod.zip')
const updater = path.resolve(__dirname, '../dist/acceptance-1.0.3/ocn_updater.ocmod.zip')
const storage = path.join(root, 'system/storage')
const archive = path.join(storage, 'marketplace/ocn_search.ocmod.zip')
const github = path.join(root, 'extension/ocn_updater/system/library/github.php')
const digest = file => createHash('sha256').update(fs.readFileSync(file)).digest('hex')
const sql = query => JSON.parse(execFileSync('php', ['-r',
  '$db = new mysqli("127.0.0.1", "root", "opencart", "opencart", (int)$argv[1]);' +
  '$result = $db->query(base64_decode($argv[2])); echo json_encode($result === true ? true : $result->fetch_all(MYSQLI_ASSOC), JSON_THROW_ON_ERROR);',
  dbPort, Buffer.from(query).toString('base64')], {encoding: 'utf8'}))

async function run() {
  assert.equal(digest(source), published[from])
  const hash = digest(candidate)
  assert.equal(hash, fs.readFileSync(candidate + '.sha256', 'utf8').split(/\s/)[0])
  const marker = 'private function request(string $url, $file = null): string {'
  const repo = 'ruOpenCart/ocn-search'
  const release = 'https://github.com/' + repo + '/releases'
  const tag = 'v' + targetVersion
  const asset = release + '/download/' + tag + '/ocn_search.ocmod.zip'
  const entry = {version: targetVersion, url: release + '/tag/' + tag, asset, sha256: hash}
  const metadata = {tag_name: tag, draft: false, prerelease: false, assets: [{
    name: 'ocn_search.ocmod.zip', state: 'uploaded', browser_download_url: asset,
    size: fs.statSync(candidate).size, digest: 'sha256:' + hash
  }]}
  const fixture = path.join(storage, 'marketplace/search-candidate.zip')
  const browser = await chromium.launch({channel: 'chrome'})
  let original
  try {
    const page = await browser.newPage({viewport: {width: 1440, height: 900}})
    page.setDefaultTimeout(18000)
    await page.goto(base + 'admin/')
    await page.fill('#input-username', 'admin')
    await page.fill('#input-password', 'admin')
    await page.click('button[type=submit]')
    await page.waitForURL(/user_token=/)
    const token = new URL(page.url()).searchParams.get('user_token')
    const url = route => base + 'admin/index.php?route=' + route + '&user_token=' + token

    if (profile === 're') {
      // The RE archive lists bundled ZIPs even when no optional extensions were installed.
      const json = async response => {
        const result = await response.json()
        assert(!result.error, JSON.stringify(result.error))
        return result
      }
      for (const [name, file] of [['updater', updater], ['search', source]]) {
        const packageCode = 'ocn_' + name
        const installed = () => sql("SELECT extension_install_id,status FROM oc_extension_install WHERE code='" + packageCode + "'")
        for (const row of installed()) {
          assert.equal(row.status, '0', 'bundled archive must be inactive')
          await json(await page.request.get(url('marketplace/installer.delete&extension_install_id=' + row.extension_install_id)))
        }
        await json(await page.request.post(url('marketplace/installer.upload'), {multipart: {file: {
          name: packageCode + '.ocmod.zip', mimeType: 'application/zip', buffer: fs.readFileSync(file)
        }}}))
        let next = url('marketplace/installer.install&page=1&extension_install_id=' + installed()[0].extension_install_id)
        for (let step = 0; next && step < 20; step++) {
          assert(next.startsWith(base + 'admin/'))
          next = (await json(await page.request.get(next))).next?.replaceAll('&amp;', '&')
        }
        assert(!next, 'all installer steps completed')
        await json(await page.request.get(url('extension/other.install&extension=' + packageCode + '&code=' + name)))
      }
    }
    assert.equal(digest(archive), published[from], 'original uploaded ZIP')
    original = fs.readFileSync(github, 'utf8')
    assert(original.includes(marker))
    fs.copyFileSync(candidate, fixture, fs.constants.COPYFILE_EXCL)
    fs.writeFileSync(github, original.replace(marker, () => marker + `
      if ($url === self::CATALOG) {
        $packages = array_fill_keys($this->sources(), ['error' => 'missing']);
        $packages['ocn_search'] = json_decode('${JSON.stringify(entry)}', true);
        return json_encode(['format' => 1, 'generated_at' => gmdate('Y-m-d\\TH:i:s\\Z'), 'packages' => $packages]);
      }
      if ($url === 'https://opencart.name/updates/versions.json') throw new \\RuntimeException('missing');
      if ($url === 'https://api.github.com/repos/${repo}/releases/latest') return '${JSON.stringify(metadata)}';
      if ($url === '${asset}' && is_resource($file)) {
        $input = fopen(DIR_STORAGE . 'marketplace/search-candidate.zip', 'rb');
        stream_copy_to_stream($input, $file);
        fclose($input);
        return '';
      }
      throw new \\RuntimeException('missing');
    `))
    const row = page.locator('tr[data-component="ocn_search"]')
    const form = action => row.locator(`form[data-action="${action}"]`)
    const store = "WHERE store_id=0 AND code='other_search'"
    const sqlState = () => ({
      settings: sql('SELECT * FROM oc_setting ' + store + ' ORDER BY setting_id'),
      events: sql("SELECT * FROM oc_event WHERE code LIKE 'ocn_search_%' ORDER BY event_id"),
      permissions: sql('SELECT user_group_id, permission FROM oc_user_group ORDER BY user_group_id'),
      history: sql("SELECT * FROM oc_ocn_settings_history WHERE scope LIKE 'search:%' ORDER BY record_id")
    })
    const versions = () => sql("SELECT version,status FROM oc_extension_install WHERE code='ocn_search'")
    const language = lang => page.context().addCookies([{name: 'language', value: lang, url: base}])
    const theme = sql("SELECT value FROM oc_setting WHERE store_id=0 AND `key`='config_theme'")[0].value
    assert.equal(theme, profile === 'theme' ? 'ai_simple' : 'basic')
    console.log('Shop and published archive checked', profile, theme, from)
    if (profile === 're' && !sql("SELECT 1 FROM oc_language WHERE code='en-gb'").length) {
      const response = await page.request.post(url('localisation/language.save'), {
        form: {name: 'English', code: 'en-gb', locale: 'en-gb,en_US.UTF-8,en_US', status: 1}
      })
      const result = await response.json()
      assert(result.success, JSON.stringify(result.error))
    }
    const languages = sql("SELECT language_id,code FROM oc_language WHERE code IN ('en-gb','ru-ru')")
    assert.equal(languages.length, 2)
    sql("UPDATE oc_language SET status=1 WHERE code IN ('en-gb','ru-ru')")
    // Vanilla demo products are English-only and RE demo products can be Russian-only.
    for (const {language_id: languageId} of languages) {
      sql(`INSERT IGNORE INTO oc_product_description (product_id, language_id, name, description, tag, meta_title, meta_description, meta_keyword)
          SELECT product_id, ${Number(languageId)}, name, description, tag, meta_title, meta_description, meta_keyword
          FROM oc_product_description WHERE name LIKE '%MacBook%' AND language_id <> ${Number(languageId)}`)
    }
    await page.goto(url(search))
    for (const limit of ['4', '3']) {
      const response = await page.request.post(url(search + '.save'), {
        form: {status: 1, suggest: 1, history: 1, limit}
      })
      assert((await response.json()).success, 'save nondefault settings')
    }
    const before = sqlState()
    assert(before.settings.some(row => row.key.endsWith('_limit') && row.value === '3'))
    assert(before.events.length > 0 && before.history.length > 0)
    assert(before.permissions.some(row => {
      const permission = JSON.parse(row.permission)
      return permission.access.includes(search) && permission.modify.includes(search)
    }))

    async function storefront(lang, keepRecent) {
      await language(lang)
      const results = base + 'index.php?route=product/search&language=' + lang + '&search=Mac'
      const response = await page.goto(results)
      assert.equal(response.status(), 200)
      assert.match(await page.locator('html').getAttribute('lang'), new RegExp('^' + lang.slice(0, 2), 'i'))
      const product = page.locator('#product-search a, main a').filter({hasText: /MacBook/}).first()
      await product.waitFor()
      const input = page.locator('#input-search')
      await input.focus()
      await input.fill('Mac')
      const box = page.locator('#' + await input.getAttribute('aria-controls'))
      await box.getByText(/MacBook/).first().waitFor()
      await input.press('ArrowDown')
      assert(await box.locator(':focus').count(), 'keyboard focus in suggestions')
      await page.keyboard.press('Escape')
      await box.waitFor({state: 'hidden'})
      if (!keepRecent) {
        await input.fill('Ma')
        await input.fill('Mac')
        const all = box.locator('.ocn-search-all')
        await all.waitFor()
        await all.press('Enter')
        await page.locator('#input-search').waitFor()
      }
      const loaded = page.locator('#input-search')
      await loaded.fill('')
      await loaded.focus()
      const recent = page.locator('#' + await loaded.getAttribute('aria-controls'))
      await recent.getByText('Mac', {exact: true}).waitFor()
    }

    async function verify(version, sha, keepRecent) {
      assert.deepEqual(versions(), [{version, status: '1'}])
      assert.equal(digest(archive), sha)
      assert.deepEqual(sqlState(), before)
      assert.equal(Number(sql("SELECT COUNT(*) AS n FROM oc_ocn_snapshots WHERE code='ocn_search' AND slot='pending'")[0].n), 0)
      for (const lang of ['en-gb', 'ru-ru']) {
        await language(lang)
        await page.setViewportSize({width: lang === 'ru-ru' ? 390 : 1440, height: 900})
        console.log('Checking admin', version, lang)
        await page.goto(url(search))
        assert.equal(await page.locator('h1').innerText(), lang === 'ru-ru' ? 'OCN: Поиск' : 'OCN: Search')
        assert.equal(await page.locator('#input-limit').inputValue(), '3')
        assert(await page.locator('#input-history').isChecked())
        await page.locator('#ocn-search-tab-version').click()
        assert.equal(await page.locator('[data-component="module"] strong').innerText(), version)
        const kit = page.locator('[data-component="kit"] .ocn-name')
        assert.equal(await kit.innerText(), 'OCN Kit')
        assert.match(await kit.getAttribute('title'), lang === 'ru-ru' ? /библиотеки/ : /library/)
        const docs = page.locator('[data-component="module"] a[href^="https://opencart.name/"]')
        assert.equal(await docs.getAttribute('href'), 'https://opencart.name/projects/ai-simple/modules/search')
        assert.equal(await docs.getAttribute('target'), '_blank')
        assert.equal(await docs.getAttribute('rel'), 'noopener noreferrer')
        if (version === targetVersion && profile !== 're') {
          const adminUrl = page.url()
          const [guide] = await Promise.all([page.waitForEvent('popup'), docs.click()])
          try {
            await guide.waitForURL('https://opencart.name/projects/ai-simple/modules/search', {waitUntil: 'commit'})
            assert.equal(page.url(), adminUrl, 'admin stays open')
          } finally {
            await guide.close()
          }
        }
        console.log('Checking storefront', version, lang)
        await storefront(lang, keepRecent)
      }
      console.log('Verified', version, 'ZIP, registry, settings, events, permissions, history, RU/EN admin and storefront')
    }

    async function action(name) {
      const payload = {code}
      if (name !== 'refresh') {
        payload.revision = await form(name).locator('input[name=revision]').getAttribute('value')
        if (name !== 'preview') payload.confirm = 1
      }
      const response = await page.request.post(url(center + '.' + name), {form: payload, maxRedirects: 0})
      assert.equal(response.status(), 303, name)
      await page.goto(url(center))
      const errors = await page.locator('#content .alert-danger').allTextContents()
      assert.deepEqual(errors.map(x => x.trim()), [], name)
      console.log('Updater', name, (await row.innerText()).replace(/\s+/g, ' ').slice(0, 175))
    }

    await verify(from, published[from], false)
    await page.goto(url(center))
    await action('refresh')
    await action('preview')
    const report = JSON.parse(sql("SELECT report FROM oc_ocn_releases WHERE code='ocn_search'")[0].report)
    assert.equal(report.preview.from, from)
    assert.equal(report.version, targetVersion)
    assert.deepEqual(report.preview.chain ?? [], [], 'direct update')
    assert.equal(await form('update').count(), 1)
    await action('update')
    assert.equal(await form('restore').count(), 1)
    await verify(targetVersion, hash, true)
    await page.goto(url(center))
    await action('refresh')
    assert.equal(await form('preview').count(), 0)
    assert.equal(await form('update').count(), 0)
    await action('restore')
    await verify(from, published[from], true)
    assert.deepEqual(sql("SELECT slot FROM oc_ocn_snapshots WHERE code='ocn_search'"), [])

    if (targetVersion === '1.1.0') {
      await page.goto(url(center))
      await action('preview')
      await action('update')
      for (const {language_id: languageId} of languages) {
        sql(`INSERT IGNORE INTO oc_product_description (product_id, language_id, name, description, tag, meta_title, meta_description, meta_keyword)
            SELECT product_id, ${Number(languageId)}, name, description, tag, meta_title, meta_description, meta_keyword
            FROM oc_product_description WHERE name='iPhone' AND language_id <> ${Number(languageId)}`)
      }
      const dictionaries = {synonyms_en: 'iPhone | MacBook Air', synonyms_ru: 'iPhone | MacBook Pro'}
      const settings = {status: 1, suggest: 1, history: 1, limit: 3, ...dictionaries}
      const save = async form => (await page.request.post(url(search + '.save'), {form})).json()
      assert((await save(settings)).success)
      assert((await save({...settings, synonyms_en: 'MacBook Air | MacBook Air'})).error.synonyms_en)
      for (const [lang, alias, other] of [['en-gb', 'MacBook Air', 'MacBook Pro'], ['ru-ru', 'MacBook Pro', 'MacBook Air']]) {
        await language(lang)
        await page.goto(url(search))
        for (const [key, value] of Object.entries(dictionaries)) {
          assert.equal(await page.locator('#input-' + key).inputValue(), value)
        }
        const query = new URLSearchParams({language: lang, search: 'iPhone'})
        const suggest = async term => {
          const params = new URLSearchParams(query)
          params.set('search', term)
          const endpoint = base + 'index.php?route=extension/ocn_search/search.suggest&' + params
          return (await (await page.request.get(endpoint)).json()).products.map(product => product.name)
        }
        assert.deepEqual(await suggest('  IPHONE  '), ['iPhone', alias])
        assert((await suggest(alias)).includes('iPhone'), 'symmetric group')
        assert(!(await suggest(other)).includes('iPhone'), 'separate dictionaries')
        await page.goto(base + 'index.php?route=product/search&sort=pd.name&order=DESC&' + query)
        const products = page.locator('#product-search a').filter({hasText: new RegExp('^\\s*(iPhone|' + alias + '|' + other + ')\\s*$')})
        assert.deepEqual((await products.allTextContents()).map(name => name.trim()), ['iPhone', alias])
      }
      console.log('Verified localized dictionaries, validation, direct priority, suggestions and sorted results')
    }
  } finally {
    if (original) fs.writeFileSync(github, original)
    if (fs.existsSync(fixture)) fs.unlinkSync(fixture)
    await browser.close()
  }
}

run().catch(error => {
  const diagnostic = String(error.stack).replace(/user_token=[a-z0-9]+/ig, '[redacted]').split('\n')
  console.error([...diagnostic.slice(0, 16), ...diagnostic.slice(16).filter(line => line.includes('update.cjs:'))].join('\n'))
  process.exitCode = 1
})
