// Isolated browser regression: uses the production builder with simulated save/AI responses.
// Run with PLAYWRIGHT_MODULE and TOS_TEST_BROWSER when Playwright/browser are not on the default path.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const script = fs.readFileSync(path.resolve(__dirname, '../assets/js/term-tos-builder.js'), 'utf8');
const draftKey = 'ischool.termTosDraft.42.fixture';
const base = {
  version: 2, school: 'Fixture school', schoolId: '123', quarter: 'All terms', schoolYear: '2026-2027',
  testTitle: 'Science test', gradeLevel: 'Grade 7', learningArea: 'Science', totalItems: 2,
  language: 'English', instructions: '', lessonPlanIds: [9],
  competencies: [{ competency: 'Describe an ecosystem.', code: '', days: 4 }],
  domains: ['Remembering', 'Understanding', 'Applying', 'Analyzing', 'Evaluating', 'Creating'].map((label, i) => ({ label, percent: [30, 20, 20, 10, 10, 10][i] })),
  testParts: [{ type: 'Short Answer', items: 2 }], questions: [],
};
const generated = [
  { question: 'Name a living component of an ecosystem.', answer: 'A plant.', cognitiveLevel: 'Remembering' },
  { question: 'Name a nonliving component of an ecosystem.', answer: 'Sunlight.', cognitiveLevel: 'Remembering' },
];
const attr = value => JSON.stringify(value).replace(/&/g, '&amp;').replace(/'/g, '&#39;');
function fixture(saved, updatedAt) {
  const fieldNames = ['school', 'schoolId', 'schoolYear', 'testTitle', 'gradeLevel', 'learningArea', 'totalItems', 'language', 'instructions'];
  return `<!doctype html><html><body>
    <form action="/teacher_tos.php?tos_id=7&tab=fixture" data-tos-save-form>
      <input type="hidden" name="action" value="save_teacher_term_tos"><input type="hidden" name="tos_payload" data-tos-payload>
      <div data-tos-tool data-teacher-id="42" data-ai-csrf-tab="fixture" data-storage-ready="1" data-saved-tos-id="7" data-saved-tos-updated="${updatedAt}" data-question-draft-saved="${saved.questions.length ? 1 : 0}" data-reset-draft="0"
        data-plans='${attr([{ id: 9, subject: 'Science', gradeLevel: 'Grade 7' }])}' data-saved='${attr(saved)}'>
        <button type="button" data-tos-page-next>Next</button><span data-tos-step-status></span>
        <section data-tos-step-panel="1">
          ${fieldNames.map(name => `<input data-tos-field="${name}">`).join('')}
          <select data-tos-field="quarter"><option>All terms</option></select>
          <input type="checkbox" value="9" data-tos-plan-select><span data-tos-plan-status></span>
        </section>
        <section data-tos-step-panel="2"><div data-tos-domain-list></div><span data-tos-domain-total></span></section>
        <section data-tos-step-panel="3">
          <div data-tos-test-parts></div><span data-tos-parts-total></span>
          <button type="button" data-tos-generate-questions>Generate</button>
          <button type="button" data-tos-clear-questions>Clear draft</button>
          <span data-tos-status></span><div data-tos-question-list></div>
        </section>
        <div data-tos-competency-list></div><p data-tos-empty-competencies></p>
        <aside><span data-tos-autosave-status></span><span data-tos-preview-status></span><div data-tos-preview></div></aside>
      </div>
    </form>
    <script>window.aiCalls=0;window.iSchoolAI={getChoice:()=>({provider:'fixture',model:'fixture'}),generateJson:async()=>{window.aiCalls++;return {questions:${JSON.stringify(generated)}};}};</script>
    <script src="/builder.js"></script>
  </body></html>`;
}
const clone = data => JSON.parse(JSON.stringify(data));
async function createSession(browser) {
  const context = await browser.newContext();
  const page = await context.newPage();
  const state = { saved: clone(base), updatedAt: 0, fail: false, hold: null, errors: [], posts: [] };
  page.on('pageerror', error => state.errors.push(error.message));
  await context.route('**/*', async route => {
    const req = route.request();
    const url = new URL(req.url());
    if (url.pathname === '/builder.js') return route.fulfill({ contentType: 'text/javascript', body: script });
    if (url.pathname !== '/teacher_tos.php') return route.fulfill({ status: 404, body: 'Wrong save URL' });
    if (req.method() !== 'POST') return route.fulfill({ contentType: 'text/html', body: fixture(state.saved, state.updatedAt) });
    const body = req.postData();
    assert.match(body, /name="action"\r\n\r\nautosave_teacher_term_tos/);
    const data = JSON.parse(body.match(/name="tos_payload"\r\n\r\n([\s\S]*?)\r\n--/)[1]);
    state.posts.push(data);
    const fail = state.fail;
    const hold = state.hold;
    state.hold = null;
    if (hold) await hold;
    if (fail) return route.fulfill({ status: 503, contentType: 'application/json', body: JSON.stringify({ ok: false, error: 'Temporary connection failure.' }) });
    state.saved = data;
    state.updatedAt = Math.floor(Date.now() / 1000);
    await route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, tosId: 7 }) });
  });
  await page.goto('http://tos.fixture/teacher_tos.php?tos_id=7&tab=fixture');
  return { context, page, state };
}
async function generate(page) {
  await page.locator('[data-tos-page-next]').click();
  await page.locator('[data-tos-page-next]').click();
  await page.locator('[data-tos-generate-questions]').click();
  await page.waitForFunction(() => document.querySelectorAll('[data-tos-question-row]').length === 2);
}
async function saved(page) {
  await page.waitForFunction(() => document.querySelector('[data-tos-autosave-status]').textContent.startsWith('Automatically saved'));
}
async function readBackup(page) {
  return page.evaluate(key => JSON.parse(localStorage.getItem(key)), draftKey);
}
async function waitFor(predicate) {
  const deadline = Date.now() + 5000;
  while (!predicate()) {
    if (Date.now() > deadline) throw new Error('Timed out waiting for simulated save');
    await new Promise(resolve => setTimeout(resolve, 20));
  }
}
(async () => {
  const browser = await chromium.launch({ headless: true, ...(process.env.TOS_TEST_BROWSER ? { executablePath: process.env.TOS_TEST_BROWSER } : {}) });
  try {
    // Generation automatically saves both questions and answers, without pressing Save draft.
    {
      const { context, page, state } = await createSession(browser);
      await generate(page); await saved(page);
      assert.equal(state.saved.questions.length, 2);
      assert.equal(state.saved.questions[1].answer, 'Sunlight.');
      assert.equal(await page.evaluate(() => window.aiCalls), 1);
      // Remove the fallback to verify restoration from the account response alone.
      await page.addInitScript(key => localStorage.removeItem(key), draftKey);
      await page.reload();
      assert.equal(await page.locator('[data-question-answer]').nth(1).inputValue(), 'Sunlight.');
      assert.equal(await page.locator('[data-tos-tool]').getAttribute('data-tos-current-page'), '3');
      assert.equal(await page.locator('[data-tos-step-panel="3"]').isVisible(), true);
      assert.equal(await page.evaluate(() => window.aiCalls), 0);
      assert.deepEqual(state.errors, []);
      await context.close(); console.log('PASS: automatic account save and refresh restoration without Save draft');
    }
    // A failed generated-content save still restores locally and retries without another AI call.
    {
      const { context, page, state } = await createSession(browser);
      await page.evaluate(() => { const gen = window.iSchoolAI.generateJson; window.iSchoolAI.generateJson = async (...args) => { await window.failSave(); return gen(...args); }; });
      await page.exposeFunction('failSave', () => { state.fail = true; });
      await generate(page);
      await page.waitForFunction(() => document.querySelector('[data-tos-autosave-status]').dataset.state === 'error');
      await page.reload();
      assert.equal(await page.locator('[data-question-answer]').nth(1).inputValue(), 'Sunlight.');
      assert.equal(await page.locator('[data-tos-tool]').getAttribute('data-tos-current-page'), '3');
      assert.equal(await page.evaluate(() => window.aiCalls), 0);
      await page.waitForFunction(() => document.querySelector('[data-tos-autosave-status]').dataset.state === 'error');
      state.fail = false;
      await saved(page); // Retry timer, without clicking any save control.
      assert.equal(state.saved.questions.length, 2);
      assert.deepEqual(state.errors, []);
      await context.close(); console.log('PASS: failed save survives refresh and retries automatically');
    }
    // A slow save response cannot replace a newer local edit with its stale payload.
    {
      const { context, page, state } = await createSession(browser);
      await generate(page); await saved(page);
      let release;
      state.hold = new Promise(resolve => { release = resolve; });
      const before = state.posts.length;
      await page.locator('[data-question-text]').first().fill('Edited question');
      await waitFor(() => state.posts.length > before);
      state.fail = true;
      await page.locator('[data-question-answer]').first().fill('Newest answer');
      release();
      await page.waitForFunction(() => document.querySelector('[data-tos-autosave-status]').dataset.state === 'error');
      assert.equal((await readBackup(page)).payload.questions[0].answer, 'Newest answer');
      await page.reload();
      assert.equal(await page.locator('[data-question-answer]').first().inputValue(), 'Newest answer');
      assert.deepEqual(state.errors, []);
      await context.close(); console.log('PASS: newer edits survive delayed saves and refresh');
    }
    // Explicitly clearing a test stays cleared even if that save initially fails.
    {
      const { context, page, state } = await createSession(browser);
      await generate(page); await saved(page); state.fail = true;
      await page.locator('[data-tos-clear-questions]').click();
      await page.waitForFunction(() => document.querySelector('[data-tos-autosave-status]').dataset.state === 'error');
      assert.equal((await readBackup(page)).payload.questions.length, 0);
      await page.reload();
      assert.equal(await page.locator('[data-tos-question-row]').count(), 0);
      state.fail = false;
      await page.evaluate(() => window.dispatchEvent(new Event('online')));
      await saved(page);
      assert.equal(state.saved.questions.length, 0);
      assert.deepEqual(state.errors, []);
      await context.close(); console.log('PASS: explicit clear persists without resurrecting old questions');
    }
    {
      const { context, page, state } = await createSession(browser);
      state.fail = true;
      await page.locator('[data-tos-page-next]').click(); await page.locator('[data-tos-page-next]').click();
      await page.locator('[data-tos-generate-questions]').click();
      await page.waitForFunction(() => document.querySelector('[data-tos-autosave-status]').textContent.includes('AI was not called'));
      assert.equal(await page.evaluate(() => window.aiCalls), 0);
      assert.deepEqual(state.errors, []);
      await context.close(); console.log('PASS: unavailable saving blocks the AI request');
    }
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
