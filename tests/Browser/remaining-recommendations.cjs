/* Controlled local checks. All accounts, inputs and ML responses are synthetic. */
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const { chromium } = require(process.env.PGAALS_PLAYWRIGHT_PATH || path.join(root, 'storage/app/qa-browser/node_modules/playwright'));
const runtime = JSON.parse(fs.readFileSync(path.join(root, 'storage/app/classification-recovery-runtime.json'), 'utf8'));
const out = process.env.PGAALS_EVIDENCE_OUTPUT;
const php = process.env.PGAALS_PHP || 'php';
const base = 'http://127.0.0.1:8097';
assert(out); fs.mkdirSync(out, { recursive: true });
const results = [], snapshots = [], jsErrors = [], cases = [];
let browser;
const add = (id, recommendation, input, expected, fn) => cases.push({ id, recommendation, input, expected, fn });
const shot = (page, name) => page.screenshot({ path: path.join(out, name), fullPage: true });
function fixture(action, key, actor='student') {
    return JSON.parse(execFileSync(php, ['scripts/qa/remaining-recommendations-fixture.php', action, key, actor], {cwd:root, encoding:'utf8'}));
}
function snap(key, label, actor='student') {
    const data=fixture('snapshot',key,actor); snapshots.push({label,captured_at_utc:new Date().toISOString(),...data});return data;
}
async function waitState(key, predicate, label, actor='student') {
    for(let i=0;i<40;i++) { const value=snap(key,label+'-'+i,actor);if(predicate(value))return value;await new Promise(resolve=>setTimeout(resolve,150)); }
    throw new Error('Timed out waiting for '+label);
}
async function login(actor='student', options={}) {
    const account=runtime.actors[actor];
    const context=await browser.newContext({viewport:{width:1366,height:900},reducedMotion:'reduce',...options});
    await context.route(/\.(mp3|ogg|wav)(\?|$)/, r=>r.fulfill({status:200,contentType:'audio/mpeg',body:''}));
    context.on('page',p=>p.on('pageerror',error=>jsErrors.push(error.message)));
    const page=await context.newPage(); page.setDefaultTimeout(12000);
    await signIn(page,account);return {context,page};
}
async function signIn(page,account) {
    await page.goto(base+'/login',{waitUntil:'domcontentloaded'});
    await page.locator('input[name=email]').fill(account.email);await page.locator('input[name=password]').fill(account.password);
    await Promise.all([page.waitForURL(url=>!url.pathname.endsWith('/login')),page.locator('button[type=submit]').click()]);
}
async function post(page,url,payload) {
    return page.evaluate(async({url,payload})=>{
        try { const response=await fetch(url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:JSON.stringify(payload)});
            return {status:response.status,body:await response.json().catch(()=>null)};
        } catch {return {status:0,body:null};}
    },{url,payload});
}
async function startQuestions(page) {
    const button=page.locator('#start-questions-button');
    if(await button.isVisible()) {
        if(await button.isDisabled()) {await page.locator('#start-timer-button').click();await page.waitForTimeout(1100);await page.locator('#end-timer-button').click();}
        await button.click();
    }
    await page.locator('[data-frog-answer="A"]:not(:disabled)').waitFor({state:'visible'});
}
async function csvEvidence(page,url,name) {
    const response=await page.request.get(base+url);assert.equal(response.status(),200);fs.writeFileSync(path.join(out,name),await response.body());
}
const save=()=>{
    fs.writeFileSync(path.join(out,'browser-results.json'),JSON.stringify({environment:'Local dedicated synthetic MySQL; browser ML responses controlled; not a live-server test',date_utc:new Date().toISOString(),results,js_errors:jsErrors},null,2));
    fs.writeFileSync(path.join(out,'before-after-snapshots.json'),JSON.stringify(snapshots,null,2));
    const csv=v=>'"'+String(v??'').replaceAll('"','""')+'"';
    fs.writeFileSync(path.join(out,'browser-results.csv'),['Recommendation,Test case and input,Expected result,Actual result,Status,Evidence and file path',...results.map(r=>[r.recommendation,r.id+': '+r.input,r.expected,r.actual,r.status,r.evidence].map(csv).join(','))].join('\n')+'\n');
};

add('I01','Assessment interruption and retry','Answer Q1 correctly; save active bank item Q3 with 60-second deadline; close and reopen after 18 seconds',
    'Restore Q3 and its original deadline, with approximately 42 seconds remaining; Q1 answer retained',async()=>{
        const {context,page}=await login();const key='adaptive_resume',id=runtime.assessments[key];
        await page.goto(base+`/student/assessments/${id}`,{waitUntil:'domcontentloaded'});await startQuestions(page);
        await shot(page,'I01-start-question.png');
        fs.writeFileSync(path.join(out,'I01-start-state.json'),JSON.stringify({question:await page.locator('#frog-question-text').innerText(),state:snap(key,'adaptive-initial').progress?.state},null,2));
        await page.locator('[data-frog-answer="A"]:not(:disabled)').click();
        await page.locator('#frog-question-text').filter({hasText:'QA Q3 challenging'}).waitFor();
        const before=await waitState(key,s=>s.progress?.state?.question_timer_index===2 && s.progress?.state?.question_deadline_ms,'q3-saved');
        await shot(page,'I01-before-close-Q3.png');await page.close();
        const closed=Date.now();await new Promise(resolve=>setTimeout(resolve,18000));
        const reopened=await context.newPage();await reopened.goto(base+`/student/assessments/${id}`,{waitUntil:'domcontentloaded'});
        if(await reopened.locator('#start-questions-button').isVisible())await reopened.locator('#start-questions-button').click();
        await reopened.waitForTimeout(500);
        const active=await reopened.locator('#frog-question-text').innerText();const after=snap(key,'q3-after-reopen');
        const remaining=Math.ceil((after.progress.state.question_deadline_ms-Date.now())/1000);
        const actual={active_question:active,remaining_seconds:remaining,closed_duration_seconds:Math.round((Date.now()-closed)/1000),deadline_unchanged:after.progress.state.question_deadline_ms===before.progress.state.question_deadline_ms,answer1:after.progress.state.answers?.[0]};
        fs.writeFileSync(path.join(out,'I01-measurements.json'),JSON.stringify(actual,null,2));await shot(reopened,'I01-after-reopen.png');
        await context.close();
        assert.match(active,/QA Q3 challenging/,'Reopen selected a different bank item');
        assert.equal(actual.deadline_unchanged,true,'Original Q3 deadline was replaced');
        assert(remaining>=38&&remaining<=43,'Expected approximately 42 seconds remaining');assert.equal(actual.answer1,'A');
        return {actual:JSON.stringify(actual),evidence:'I01-measurements.json; I01-before-close-Q3.png; I01-after-reopen.png'};
    });

// Additional scenarios are registered below; case filters make before/after fixes reproducible.
add('I02','Assessment interruption and retry','Numeracy: select an option online, another offline; close, reconnect and reopen in the same browser',
    'Both selections and the original item deadline restored to the same attempt',async()=>{
        const {context,page}=await login();const key='num_offline',id=runtime.assessments[key];
        const open=async p=>{await p.goto(base+`/student/assessments/${id}`,{waitUntil:'domcontentloaded'});const guide=p.locator('[data-numeracy-guide-proceed]:visible');if(await guide.isVisible())await guide.click();await p.locator('[data-ng-option]:visible').first().waitFor();};
        await open(page);const config=await page.locator('[data-worksheet-config]').evaluate(el=>JSON.parse(el.textContent));
        await page.locator('[data-ng-option]:visible').first().click();
        const before=await waitState(key,s=>Object.keys(s.progress?.state?.pages?.[0]?.responses||{}).length>0,'numeracy-online-answer');
        await context.setOffline(true);await page.locator('[data-ng-option]:visible').nth(1).click();await page.waitForTimeout(850);
        const expected=await page.evaluate(k=>JSON.parse(localStorage.getItem(k)).pages[0].responses,config.storageKey);
        await page.close();await context.setOffline(false);const restored=await context.newPage();await open(restored);
        const after=await waitState(key,s=>JSON.stringify(s.progress?.state?.pages?.[0]?.responses)===JSON.stringify(expected),'numeracy-offline-restored');
        assert.equal(after.progress_rows,1);assert.equal(after.result_rows,0);
        assert.deepEqual(after.progress.state.game_timers,before.progress.state.game_timers);
        assert((await restored.locator('[data-ng-option][aria-pressed=true]:visible').count())>=2);
        await shot(restored,'I02-numeracy-offline-restored.png');await context.close();
        return {actual:'Two selected divisors restored and synchronized; one attempt, no result, original deadline unchanged. Recovery required the same browser and reconnection.',evidence:'I02-numeracy-offline-restored.png; before-after-snapshots.json'};
    });

async function rewardView(page,key,label) {
    await page.goto(base+'/student/learning?subject=numeracy',{waitUntil:'domcontentloaded'});
    const badges=await page.locator('.learning-badges [data-unlocked=true]').allTextContents();
    const state=snap(key,label,'rewards');
    await page.goto(base+'/profile',{waitUntil:'domcontentloaded'});
    const profileText=await page.locator('body').innerText();
    if(state.rank===1){assert(profileText.includes('Top Rank'),'Profile must display the computed first-place badge');assert(profileText.includes('#1'),'Profile must display the computed rank');}
    return {state,badges};
}
const sameRewards=(a,b)=>{
    for(const key of ['result_rows','assessment_exp','total_exp','reward_rows','reward_coins','wallet','rank','achievement_rows','achievement_points','worksheet_attempt_rows'])assert.equal(b[key],a[key],key+' changed after retry/login');
    assert.deepEqual(b.result_ids,a.result_ids);
};
add('I03','Assessment interruption and retry','Numeracy: discard confirmation after server commit; retry; refresh; sign out and sign in',
    'One worksheet/result/reward, same EXP, wallet, rank and earned badge state after retry and login',async()=>{
        const {context,page}=await login('rewards');const key='num_lost',id=runtime.assessments[key];
        await page.goto(base+`/student/assessments/${id}`,{waitUntil:'domcontentloaded'});
        const payload=fixture('payload',key,'rewards');snap(key,'numeracy-before-lost-confirmation','rewards');let dropped=false;
        await context.route(`**/student/worksheets/${id}/submit`,async route=>{if(!dropped){dropped=true;await route.fetch();return route.abort('failed');}return route.continue();});
        const first=await post(page,`/student/worksheets/${id}/submit`,payload);assert.equal(first.status,0);
        const committed=snap(key,'numeracy-committed-response-lost','rewards');assert.equal(committed.result_rows,1);assert.equal(committed.reward_rows,1);assert.equal(committed.worksheet_attempt_rows,1);
        const retry=await post(page,`/student/worksheets/${id}/submit`,payload);assert.equal(retry.status,200);
        const retried=snap(key,'numeracy-after-duplicate-retry','rewards');sameRewards(committed,retried);
        const after=await rewardView(page,key,'numeracy-after-retry-and-reward-page');assert(after.badges.length>=1);
        await page.reload({waitUntil:'domcontentloaded'});sameRewards(after.state,snap(key,'numeracy-after-profile-refresh','rewards'));
        await post(page,'/logout',{});await signIn(page,runtime.actors.rewards);
        const loginState=await rewardView(page,key,'numeracy-after-signin');sameRewards(after.state,loginState.state);assert.deepEqual(loginState.badges,after.badges);
        await shot(page,'I03-numeracy-profile-after-signin.png');fs.writeFileSync(path.join(out,'I03-badge-comparison.json'),JSON.stringify({after_retry:after.badges,after_signin:loginState.badges},null,2));await context.close();
        return {actual:`One result, one worksheet and one coin transaction; ${retried.assessment_exp} assessment EXP and ${retried.reward_coins} coins. Totals, rank and badges unchanged after refresh/sign-in.`,evidence:'before-after-snapshots.json; I03-badge-comparison.json; I03-numeracy-profile-after-signin.png'};
    });
add('I04','Assessment interruption and retry','Numeracy: simultaneous identical submissions from two tabs and two independent PHP servers',
    'Both calls return the same worksheet; one result/reward; no duplicate EXP or coins',async()=>{
        const {context,page}=await login('rewards');const key='num_concurrent',id=runtime.assessments[key];
        await page.goto(base+`/student/assessments/${id}`,{waitUntil:'domcontentloaded'});const second=await context.newPage();await second.goto(`http://127.0.0.1:8098/student/assessments/${id}`,{waitUntil:'domcontentloaded'});
        const payload=fixture('payload',key,'rewards');const before=snap(key,'numeracy-before-concurrent','rewards');
        const replies=await Promise.all([post(page,`/student/worksheets/${id}/submit`,payload),post(second,`/student/worksheets/${id}/submit`,payload)]);
        assert(replies.every(r=>r.status===200));assert.equal(new URL(replies[0].body.url).pathname,new URL(replies[1].body.url).pathname);
        const after=snap(key,'numeracy-after-concurrent','rewards');assert.equal(after.result_rows,1);assert.equal(after.reward_rows,1);assert.equal(after.worksheet_attempt_rows,1);
        assert.equal(after.wallet-before.wallet,after.reward_coins);assert.equal(after.total_exp-before.total_exp,after.assessment_exp);
        await rewardView(page,key,'numeracy-concurrent-rewards-rendered');await shot(page,'I04-concurrent-numeracy-profile.png');await context.close();
        return {actual:`Both HTTP 200 responses reference the same worksheet. One result/reward; EXP delta ${after.assessment_exp}; wallet delta ${after.reward_coins}.`,evidence:'before-after-snapshots.json; I04-concurrent-numeracy-profile.png'};
    });
add('I05','Rewards, privacy and security','Literacy: submit six correct answers, repeat the same request, refresh and sign in again',
    'Exactly 300 assessment EXP and 35 coins once; same saved result, wallet, rank and badge state',async()=>{
        const {context,page}=await login('rewards');const key='reward_retry',id=runtime.assessments[key];
        await page.goto(base+`/student/assessments/${id}`,{waitUntil:'domcontentloaded'});const payload=fixture('payload',key,'rewards');snap(key,'literacy-before-submit','rewards');
        const first=await post(page,`/student/assessments/${id}/submit`,payload);assert.equal(first.status,200);
        const once=snap(key,'literacy-after-first-submit','rewards');assert.equal(once.assessment_exp,300);assert.equal(once.reward_coins,35);
        const repeat=await post(page,`/student/assessments/${id}/submit`,payload);assert.equal(repeat.status,200);sameRewards(once,snap(key,'literacy-after-repeated-submit','rewards'));
        const beforeLogin=await rewardView(page,key,'literacy-reward-state-before-signout');await page.reload({waitUntil:'domcontentloaded'});sameRewards(beforeLogin.state,snap(key,'literacy-after-refresh','rewards'));
        await post(page,'/logout',{});await signIn(page,runtime.actors.rewards);const afterLogin=await rewardView(page,key,'literacy-after-signin');sameRewards(beforeLogin.state,afterLogin.state);assert.deepEqual(beforeLogin.badges,afterLogin.badges);
        await shot(page,'I05-literacy-profile-after-signin.png');await context.close();
        return {actual:'One result and one reward; 300 assessment EXP and 35 coins. Wallet, total EXP, rank and badge list unchanged by repeat, refresh and sign-in.',evidence:'before-after-snapshots.json; I05-literacy-profile-after-signin.png'};
    });
add('C01','Classification conflict and teacher review','Inspect Literacy agreement/disagreement and Numeracy agreement/disagreement; record owner-teacher review',
    'Separate official and ML labels; matching/disagreement status correct; review keeps official result',async()=>{
        const {context,page}=await login('teacher');
        const entries=[['literacy_agree','matching','Independent'],['conflict','disagreement','Frustration'],['numeracy_agree','matching','Proficient'],['numeracy_disagree','disagreement','Beginning']];
        for(const [key,status,label] of entries){const id=runtime.submissions[key];await page.goto(base+`/teacher/submissions/${id}/classification-review`,{waitUntil:'domcontentloaded'});
            await page.locator(`[data-classification-comparison][data-status=${status}]`).waitFor();assert((await page.locator('body').innerText()).includes(label));
            if(status==='disagreement'){await page.locator('#classification-reason').fill('Controlled test: inspected the saved evidence and retained the official formula-based result.');await page.getByRole('button',{name:'Record teacher review',exact:true}).click();await page.getByText('Teacher reviewed this disagreement.',{exact:false}).waitFor();}
            await csvEvidence(page,`/teacher/submissions/${id}/classification-review.csv`,`C01-${key}.csv`);await shot(page,`C01-${key}.png`);
        }
        await page.goto(base+'/dashboard',{waitUntil:'domcontentloaded'});assert.equal((await page.locator('body').innerText()).includes('Server Error'),false);await shot(page,'C01-teacher-dashboard.png');await context.close();
        return {actual:'All four cases displayed the expected status/official label. Teacher reviews retained Frustration and Beginning and exported review history. Teacher dashboard loaded.',evidence:'C01-*.csv; C01-*.png'};
    });
add('C02','Classification conflict and teacher review','Correct two oral records to 97% and 95%; ML fixture deliberately unavailable for 95%',
    'Correction saved with reason/history; 97% prediction current; 95% prediction outdated; rewards issued after confirmation',async()=>{
        const {context,page}=await login('teacher');
        for(const [key,miscues,status] of [['oral_correction','3','matching'],['oral_unavailable','5','outdated']]){
            const id=runtime.submissions[key];await page.goto(base+`/teacher/submissions/${id}/classification-review`,{waitUntil:'domcontentloaded'});
            await page.getByRole('link',{name:'Review or correct oral observations'}).click();await page.locator('#phil-miscues').fill(miscues);await page.locator('#oral-review-reason').fill('Controlled sample: rechecked the passage and corrected the recorded error count.');
            await page.getByRole('button',{name:'Save scoring',exact:false}).click();await page.locator(`[data-classification-comparison][data-status=${status}]`).waitFor();
            await page.goto(base+`/teacher/submissions/${id}/classification-review`,{waitUntil:'domcontentloaded'});await csvEvidence(page,`/teacher/submissions/${id}/classification-review.csv`,`C02-${key}.csv`);await shot(page,`C02-${key}.png`);
        }
        await context.close();return {actual:'97% correction produced matching/current prediction. 95% correction remained official while old ML was outdated; both correction histories exported. Reward details also checked by backend tests.',evidence:'C02-oral_correction.csv; C02-oral_unavailable.csv; C02-*.png'};
    });
add('F01','Student and teacher features','Open teacher learning dashboard on desktop/mobile and attempt access as student',
    'Teacher miscue/competency evidence visible; student access denied; no page overflow',async()=>{
        const {context,page}=await login('teacher');await page.goto(base+'/teacher/learning',{waitUntil:'domcontentloaded'});const text=await page.locator('body').innerText();
        assert(/competenc/i.test(text));assert(/miscue/i.test(text));await shot(page,'F01-teacher-learning-desktop.png');await page.setViewportSize({width:375,height:812});assert((await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth))<=1);await shot(page,'F01-teacher-learning-mobile.png');await context.close();
        const student=await login();const denied=await student.page.request.get(base+'/teacher/learning');assert.equal(denied.status(),403);await student.context.close();
        return {actual:'Teacher dashboard showed competency and miscue sections on 1366px/375px views; student request returned HTTP 403.',evidence:'F01-teacher-learning-desktop.png; F01-teacher-learning-mobile.png'};
    });
add('F02','Student and teacher features','Narration start/stop, no installed voice, and unavailable speech API using controlled browser API fixtures',
    'Start requests speech, Stop cancels; missing voice/API presents readable fallback',async()=>{
        const {context,page}=await login();
        await context.addInitScript(()=>{window.__speech={speaks:0,cancels:0};window.SpeechSynthesisUtterance=class{constructor(text){this.text=text;}};Object.defineProperty(window,'speechSynthesis',{configurable:true,value:{getVoices:()=>[{localService:true,lang:'en-PH'}],cancel:()=>window.__speech.cancels++,speak:()=>window.__speech.speaks++}});});
        await page.goto(base+'/student/learning?subject=literacy',{waitUntil:'domcontentloaded'});await page.locator('[data-narration-start]').click();assert.equal(await page.evaluate(()=>window.__speech.speaks),1);await page.locator('[data-narration-stop]').click();assert((await page.locator('[data-narration-status]').innerText()).includes('Reading stopped'));assert((await page.evaluate(()=>window.__speech.cancels))>=2);await shot(page,'F02-narration-stopped.png');
        await page.evaluate(()=>speechSynthesis.getVoices=()=>[]);await page.locator('[data-narration-start]').click();assert((await page.locator('[data-narration-status]').innerText()).includes('No installed offline voice'));await shot(page,'F02-no-voice-fallback.png');await context.close();
        const unavailable=await login();await unavailable.context.addInitScript(()=>Object.defineProperty(window,'speechSynthesis',{value:undefined,configurable:true}));await unavailable.page.goto(base+'/student/learning?subject=literacy',{waitUntil:'domcontentloaded'});assert(await unavailable.page.locator('[data-narration-start]').isDisabled());assert((await unavailable.page.locator('[data-narration-status]').innerText()).includes('unavailable'));await unavailable.context.close();
        return {actual:'Controlled API: start invoked speech once, Stop cancelled it; no-voice fallback appeared; unavailable API disabled Listen. Audible real-device output was not assessed.',evidence:'F02-narration-stopped.png; F02-no-voice-fallback.png'};
    });
add('F03','Student and teacher features','Download an authorized Numeracy worksheet PDF for subsequent offline opening',
    'HTTP 200 PDF attachment with a valid PDF header',async()=>{
        const {context,page}=await login();const response=await page.request.get(base+`/assessments/${runtime.assessments.num_offline}/worksheet.pdf`);assert.equal(response.status(),200);assert(response.headers()['content-type'].includes('application/pdf'));const data=await response.body();assert(data.subarray(0,5).toString()==='%PDF-');fs.writeFileSync(path.join(out,'F03-numeracy-worksheet.pdf'),data);await context.close();
        return {actual:`Downloaded ${data.length} bytes as a PDF attachment. Offline open/render is recorded separately by the PDF verification command.`,evidence:'F03-numeracy-worksheet.pdf'};
    });
add('F04','Student and teacher features','Clock-controlled test of 20 active minutes, then acknowledgement',
    'Reminder hidden before 20 minutes, visible at threshold, hidden/reset after acknowledgement',async()=>{
        const {context,page}=await login();await page.clock.install();await page.goto(base+'/student/learning?subject=numeracy',{waitUntil:'domcontentloaded'});await page.bringToFront();assert(await page.evaluate(()=>document.hasFocus()));
        const remind=page.locator('[data-session-reminder]');assert.equal(await remind.getAttribute('data-minutes'),'20');
        for(let i=0;i<23;i++){await page.evaluate(()=>document.dispatchEvent(new Event('pointerdown')));await page.clock.runFor(50000);}
        await page.evaluate(()=>document.dispatchEvent(new Event('pointerdown')));await page.clock.runFor(45000);assert(await remind.isHidden());await page.clock.runFor(5000);assert(await remind.isVisible());await shot(page,'F04-twenty-minute-reminder.png');await page.locator('[data-break-done]').click();assert(await remind.isHidden());await context.close();
        return {actual:'With the browser clock advanced through active intervals, reminder was hidden at 19:55, visible at 20:00 and reset by I took a break. This is accelerated timing verification.',evidence:'F04-twenty-minute-reminder.png'};
    });
add('F05','Student and teacher features','Inspect practice text contrast, primary controls, saved-progress feedback and desktop/mobile layout',
    'Selected primary controls at least 48px; normal text contrast at least 4.5:1; no horizontal page overflow',async()=>{
        const {context,page}=await login();await page.goto(base+'/student/learning?subject=literacy',{waitUntil:'domcontentloaded'});
        const measurements=await page.locator('.learning-card p').first().evaluate(el=>{
            const rgb=s=>(s.match(/[\d.]+/g)||[]).slice(0,3).map(Number);const c=rgb(getComputedStyle(el).color);let parent=el,bg=[];
            while(parent){const value=getComputedStyle(parent).backgroundColor;if(value!=='rgba(0, 0, 0, 0)'&&value!=='transparent'){bg=rgb(value);break;}parent=parent.parentElement;}if(bg.length!==3)bg=[255,255,255];
            const luminance=a=>a.map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((n,v,i)=>n+v*[.2126,.7152,.0722][i],0);const a=luminance(c),b=luminance(bg);return {foreground:c,background:bg,contrast:(Math.max(a,b)+.05)/(Math.min(a,b)+.05)};
        });
        const sizes=await page.locator('[data-narration-start],.learning-form button[type=submit]').evaluateAll(els=>els.map(el=>({label:el.textContent.trim(),width:el.getBoundingClientRect().width,height:el.getBoundingClientRect().height})));
        fs.writeFileSync(path.join(out,'F05-ui-measurements.json'),JSON.stringify({measurements,sizes},null,2));await shot(page,'F05-student-desktop.png');
        assert(measurements.contrast>=4.5,'Selected normal text contrast below 4.5:1');assert(sizes.every(s=>s.width>=48&&s.height>=48),'Selected primary touch control below 48px');
        await page.setViewportSize({width:375,height:812});assert((await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth))<=1);await shot(page,'F05-student-mobile.png');await context.close();
        return {actual:`Selected text contrast ${measurements.contrast.toFixed(2)}:1; sampled primary controls meet 48px; no page overflow at 375px. This is a sampled check, not a complete accessibility certification.`,evidence:'F05-ui-measurements.json; F05-student-desktop.png; F05-student-mobile.png'};
    });
add('F06','Student and teacher features','Forgot-password page, visible back-to-login link, registration layout at desktop/mobile widths',
    'Both forms render; back link leads to login; no horizontal page overflow',async()=>{
        const context=await browser.newContext({viewport:{width:1366,height:900},reducedMotion:'reduce'});const page=await context.newPage();
        await page.goto(base+'/forgot-password',{waitUntil:'domcontentloaded'});assert(await page.locator('input[name=email]').isVisible());const link=page.getByRole('link',{name:/back.*log.?in/i});assert(await link.isVisible());await shot(page,'F06-forgot-password-desktop.png');await link.click();assert(new URL(page.url()).pathname==='/login');
        await page.setViewportSize({width:375,height:812});await page.goto(base+'/forgot-password',{waitUntil:'domcontentloaded'});assert((await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth))<=1);await shot(page,'F06-forgot-password-mobile.png');await page.goto(base+'/register',{waitUntil:'domcontentloaded'});assert((await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth))<=1);await shot(page,'F06-register-mobile.png');await context.close();
        return {actual:'Password recovery and registration forms rendered at desktop/mobile widths; Back to login opened /login. Valid/mismatched/duplicate/pending registration and reset flows are covered in backend evidence.',evidence:'F06-forgot-password-desktop.png; F06-forgot-password-mobile.png; F06-register-mobile.png'};
    });

add('F07','Student and teacher features','Inspect numeracy teacher-label contrast in space, meadow and crystal themes at 1366px and 375px',
    'Teacher label and name have at least 4.5:1 contrast against an opaque panel independent of the theme image; no horizontal page overflow',async()=>{
        const {context,page}=await login();await page.goto(base+'/student/assessments/'+runtime.assessments.num_offline,{waitUntil:'domcontentloaded'});
        const measurements=[];
        for(const width of [1366,375]) {
            await page.setViewportSize({width,height:900});
            for(const theme of ['space','meadow','crystal']) {
                await page.locator('[data-worksheet-theme-choice="'+theme+'"]').click();
                await page.waitForFunction(theme=>document.querySelector('.worksheet-galaxy-mode').dataset.worksheetTheme===theme,theme);
                measurements.push(await page.locator('.worksheet-page > .teacher-identity').evaluate((el,{width,theme})=>{
                    const rgb=s=>(s.match(/[\d.]+/g)||[]).map(Number);
                    const background=rgb(getComputedStyle(el).backgroundColor);
                    const opaque=background.length===3||background[3]===1;
                    const effective=opaque?background.slice(0,3):rgb(getComputedStyle(el.closest('main')).backgroundColor).slice(0,3);
                    const lum=c=>c.map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((sum,v,i)=>sum+v*[.2126,.7152,.0722][i],0);
                    const labels=[...el.querySelectorAll('small,strong')].map(node=>{const foreground=rgb(getComputedStyle(node).color).slice(0,3);const a=lum(foreground),b=lum(effective);return {label:node.tagName,foreground,contrast:(Math.max(a,b)+.05)/(Math.min(a,b)+.05)};});
                    return {width,theme,panel_background:background,opaque,labels,page_overflow:document.documentElement.scrollWidth-innerWidth,background_note:opaque?'Opaque label panel':'Fallback background only; theme image may vary'};
                },{width,theme}));
                await shot(page,`F07-${theme}-${width}.png`);
            }
        }
        fs.writeFileSync(path.join(out,'F07-ui-measurements.json'),JSON.stringify(measurements,null,2));
        await context.close();
        assert(measurements.every(m=>m.opaque&&m.labels.every(l=>l.contrast>=4.5)),'Teacher label has inadequate contrast or no opaque panel over the theme image');
        assert(measurements.every(m=>m.page_overflow<=1),'Worksheet page overflows the viewport');
        return {actual:`Teacher label/name contrast ${Math.min(...measurements.flatMap(m=>m.labels.map(l=>l.contrast))).toFixed(2)}:1 or higher; opaque panel and no horizontal overflow in six theme/viewport combinations.`,evidence:'F07-ui-measurements.json; F07-*.png'};
    });

(async()=>{
    browser=await chromium.launch({executablePath:process.env.PGAALS_CHROME||'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true,args:['--enable-unsafe-swiftshader']});
    try {
        for(const c of cases) {
            if(process.env.PGAALS_CASE_FILTER && !process.env.PGAALS_CASE_FILTER.split(',').includes(c.id))continue;
            try {const outcome=await c.fn();results.push({...c,fn:undefined,status:'Passed',actual:outcome.actual,evidence:outcome.evidence||''});console.log('PASS '+c.id);}
            catch(error) {
                const open=browser.contexts().flatMap(context=>context.pages()).filter(p=>!p.isClosed()).at(-1);
                if(open) {
                    await shot(open,c.id+'-failure.png').catch(()=>{});
                    fs.writeFileSync(path.join(out,c.id+'-visible-error-state.json'),JSON.stringify({question:await open.locator('#frog-question-text').innerText().catch(()=>null),text:(await open.locator('body').innerText().catch(()=>'' )).slice(-1800)},null,2));
                }
                results.push({...c,fn:undefined,status:error.notTested?'Not Tested':'Failed',actual:error.message,evidence:c.id+'-failure.png; '+c.id+'-visible-error-state.json'});console.log((error.notTested?'NOT TESTED ':'FAIL ')+c.id+': '+error.message);
            }
            save();
        }
    } finally {await browser.close();save();}
    process.exitCode=results.some(r=>r.status==='Failed')?1:0;
})().catch(error=>{console.error(error.message);process.exitCode=1;});
