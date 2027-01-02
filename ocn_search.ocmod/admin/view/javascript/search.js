(() => {
  const root = document.querySelector('#ocn-search-editor')
  if (!root) return
  const form = root.querySelector('#form-ocn-search')
  const message = form.querySelector('[data-message]')
  const historyPanel = form.querySelector('[data-settings-history]')
  const tabs = [...form.querySelectorAll('[data-tab]')]
  const modify = form.dataset.modify === '1'
  const snapshot = () => JSON.stringify([...new FormData(form)])
  let saved = snapshot()
  let destination = ''
  const dirty = () => modify && snapshot() !== saved
  const dialog = document.getElementById('ocn-search-discard')
  const reset = root.querySelector('[data-settings-reset]')
  reset?.addEventListener('click', () => {
    if (form.hasAttribute('aria-busy')) return
    destination = ''
    document[Symbol.for('ocn.kit.ui.1')].show(dialog, reset)
  })
  root.closest('#content').addEventListener('click', event => {
    const link = event.target.closest('.breadcrumb a, .ocn-ui-actions a')
    if (!link || link.target === '_blank' || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return
    if (!dirty() && !form.hasAttribute('aria-busy')) return
    event.preventDefault()
    if (form.hasAttribute('aria-busy')) return
    destination = link.href
    document[Symbol.for('ocn.kit.ui.1')].show(dialog, link)
  })
  dialog?.querySelector('[data-search-discard]').addEventListener('click', () => {
    saved = snapshot()
    if (destination) location.assign(destination)
    else location.reload()
  })
  window.addEventListener('beforeunload', event => {
    if (!dirty() && !form.hasAttribute('aria-busy')) return
    event.preventDefault()
    event.returnValue = ''
  })

  function select(button) {
    for (const item of tabs) {
      item.setAttribute('aria-selected', String(item === button))
      item.tabIndex = item === button ? 0 : -1
      document.getElementById(item.getAttribute('aria-controls')).hidden = item !== button
    }
  }

  for (const item of tabs) {
    item.addEventListener('click', () => select(item))
    item.addEventListener('keydown', event => {
      const index = tabs.indexOf(item)
      const target = {
        ArrowLeft: (index + tabs.length - 1) % tabs.length,
        ArrowRight: (index + 1) % tabs.length,
        Home: 0,
        End: tabs.length - 1
      }[event.key]
      if (target === undefined) return
      event.preventDefault()
      select(tabs[target])
      tabs[target].focus()
    })
  }

  for (const button of form.querySelectorAll('[data-report-dictionary]')) {
    button.addEventListener('click', () => {
      const field = form.elements.namedItem(button.dataset.reportDictionary)
      const term = button.dataset.reportTerm
      const normalize = value => value.trim().replace(/\s+/gu, ' ').toLowerCase()
      let offset = 0
      for (const line of field.value.split('\n')) {
        if (line.split('|').some(value => normalize(value) === term)) {
          select(tabs[0])
          field.focus()
          field.setSelectionRange(offset, offset + line.length)
          return
        }
        offset += line.length + 1
      }
      const current = field.value.trimEnd()
      field.value = (current ? current + '\n' : '') + term + ' | '
      select(tabs[0])
      field.focus()
      field.setSelectionRange(field.value.length, field.value.length)
    })
  }

  form.addEventListener('submit', async event => {
    event.preventDefault()
    if (!modify || form.hasAttribute('aria-busy')) return
    const invalid = form.querySelector(':invalid')
    if (invalid) {
      select(tabs[0])
      return invalid.reportValidity()
    }
    const submitter = event.submitter
    const values = new FormData(form)
    if (submitter?.name) values.append(submitter.name, submitter.value)
    const submitted = snapshot()
    message.hidden = true
    form.setAttribute('aria-busy', 'true')
    const actions = root.querySelectorAll('button[form="form-ocn-search"], [data-settings-reset]')
    for (const action of actions) action.disabled = true
    try {
      const response = await fetch(form.action, { method: 'POST', body: values })
      const data = await response.json()
      if (!response.ok || !data.success) {
        const errors = data.error || {}
        const field = document.getElementById('input-' + Object.keys(errors)[0])
        if (field) {
          select(tabs[0])
          field.focus()
        }
        throw new Error((typeof errors === 'string' ? errors : Object.values(errors).join(' ')) || form.dataset.failure)
      }
      saved = submitted
      if (submitter?.value === 'save_close' && !dirty()) {
        form.removeAttribute('aria-busy')
        location.assign(form.dataset.return)
        return
      }
      historyPanel?.dispatchEvent(new Event('ocn:settings-saved'))
      message.className = 'alert alert-success'
      message.textContent = data.success
    } catch (error) {
      message.className = 'alert alert-danger'
      message.textContent = error instanceof SyntaxError ? form.dataset.failure : error.message
    } finally {
      form.removeAttribute('aria-busy')
      for (const action of actions) action.disabled = false
      message.hidden = false
      message.scrollIntoView({ block: 'center' })
    }
  })
})()
