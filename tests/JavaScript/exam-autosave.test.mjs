import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

// Import actual Vite component source without starting Alpine/browser.
const source = await readFile(new URL('../../resources/js/components/exam-autosave.js',import.meta.url),'utf8');
const {default: create} = await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
function make() {
    const c = create();
    Object.assign(c,{ready:true,remaining:100,attemptId:1,revision:1,position:1,total:3,
        endpoint:'https://example.test/sync',baseUrl:'https://example.test/main',csrf:'fixture',
        $root:{querySelector:()=>null},tick(){},collect(){return {answer:this.value,flagged:false};},value:'item_01',
        scheduleRetry(){this.message='retry';}});
    return c;
}
function cleanup(c){clearTimeout(c.debounce);clearTimeout(c.retry);clearInterval(c.timer);}
function response(data, extra={}) {
    const pos=data.action==='next'?2:data.action==='go'?data.target:1;
    return {ok:true,status:200,json:async()=>({request_id:data.request_id,attempt_id:1,revision:data.revision+1,
        current_revision:data.revision+1,position:pos,question_position:1,question_answered:true,question_flagged:false,answered:1,...extra})};
}
// Node has a navigator object in modern releases; override it only for this test process.
Object.defineProperty(globalThis,'navigator',{configurable:true,value:{onLine:true}});
let moved=[];
globalThis.window={location:{assign:url=>moved.push(url)}};

test('lost response retries exact body and request ID', async()=>{
    const c=make(); const bodies=[];
    globalThis.fetch=async(url,opt)=>{bodies.push(opt.body);if(bodies.length===1)throw new Error('lost');return response(JSON.parse(opt.body));};
    c.dirty=true; await c.pump(); assert.equal(c.revision,1); assert.ok(c.flight); assert.equal(c.message,'retry');
    await c.pump(); assert.equal(bodies[0],bodies[1]); assert.equal(c.revision,2); assert.equal(c.flight,null); assert.equal(c.pending(),false); cleanup(c);
});
test('queued edit uses new request ID and acknowledged revision', async()=>{
    const c=make(); let resolve; const bodies=[];
    globalThis.fetch=async(url,opt)=>{const body=JSON.parse(opt.body);bodies.push(body);if(bodies.length===1)return new Promise(r=>resolve=()=>r(response(body)));return response(body);};
    c.dirty=true; const first=c.pump(); c.value='item_02'; c.dirty=true;
    await c.pump(); assert.equal(bodies.length,1); resolve(); await first; cleanup(c);
    await c.pump(); assert.equal(bodies[1].revision,2); assert.notEqual(bodies[1].request_id,bodies[0].request_id); assert.equal(bodies[1].answer,'item_02'); assert.equal(c.revision,3); cleanup(c);
});
test('answer acknowledgement updates the navigator from the Alpine component root', async () => {
    const component = make();
    const attributes = new Map();
    const flag = { hidden: true };
    const tile = {
        dataset: {},
        setAttribute(name, value) { attributes.set(name, value); },
        querySelector() { return flag; },
    };
    component.$el = { querySelector: () => null };
    component.$root.querySelector = (selector) => {
        assert.equal(selector, '[data-question-position="1"]');
        return tile;
    };
    globalThis.fetch = async (url, options) => response(JSON.parse(options.body), { question_flagged: true });
    component.dirty = true;
    await component.pump();
    assert.deepEqual(tile.dataset, { answered: '1', flagged: '1' });
    assert.equal(attributes.get('aria-label'), 'Soal 1, terjawab, ragu-ragu');
    assert.equal(flag.hidden, false);
    cleanup(component);
});
test('navigation waits for ACK then loads the approved question without leaving', async()=>{
    const c=make(); let resolve; moved=[]; const calls=[];
    c.fragmentUrl='/fragment';
    c.replaceQuestion=data=>{ c.position=data.position; };
    globalThis.fetch=async(url,opt)=>{
        calls.push(url);
        if (opt.body) return new Promise(r=>resolve=()=>r(response(JSON.parse(opt.body))));
        return {ok:true,json:async()=>({attempt_id:1,position:3,revision:2,epoch:0,html:'<p>Soal</p>',endpoint:'/sync/3',type:'essay'})};
    };
    c.intent={action:'go',target:3}; const first=c.pump();
    assert.equal(c.position,1); assert.equal(calls.length,1); resolve(); await first;
    assert.equal(calls[1],'/fragment/3'); assert.equal(c.position,3);
    assert.equal(c.leaving,false); assert.deepEqual(moved,[]); cleanup(c);
});
test('a failed fragment can be retried without replaying the acknowledged save', async()=>{
    const c=make(); let posts=0, reads=0;
    c.fragmentUrl='/fragment'; c.replaceQuestion=data=>{ c.position=data.position; };
    globalThis.fetch=async(url,opt)=>{
        if (opt.body) { posts++; return response(JSON.parse(opt.body)); }
        if (++reads===1) throw Error('lost fragment');
        return {ok:true,json:async()=>({attempt_id:1,position:2,revision:2,epoch:0,html:'<p>Soal</p>',endpoint:'/sync/2',type:'essay'})};
    };
    c.intent={action:'next',target:null}; await c.pump();
    assert.equal(c.destination,2); assert.equal(c.locked(),true);
    await c.retryNavigation();
    assert.equal(posts,1); assert.equal(reads,2); assert.equal(c.position,2); assert.equal(c.destination,null);
    cleanup(c);
});
test('409 stops queue and never overwrites with newer revision', async()=>{
    const c=make(); let calls=0;
    globalThis.fetch=async()=>{calls++;return {ok:false,status:409};}; c.dirty=true; await c.pump(); await c.pump();
    assert.equal(c.fatal,true); assert.equal(calls,1); assert.equal(c.revision,1); cleanup(c);
});
test('old replay ACK cannot overwrite newer revision',async()=>{
    const c=make(); globalThis.fetch=async(url,opt)=>response(JSON.parse(opt.body),{current_revision:3});
    c.dirty=true; await c.pump(); assert.equal(c.fatal,true); assert.equal(c.revision,1); cleanup(c);
});
test('offline and deadline block sends; online retry resumes only before deadline', async()=>{
    const c=make(); let calls=0;
    globalThis.fetch=async(url,opt)=>{calls++;return response(JSON.parse(opt.body));};
    navigator.onLine=false; c.dirty=true; await c.pump(); assert.equal(calls,0); assert.equal(c.pending(),true);
    navigator.onLine=true; await c.pump(); assert.equal(calls,1); c.dirty=true; c.remaining=0; await c.pump(); assert.equal(calls,1); cleanup(c);
});
test('422 retains editable pending answer but does not auto retry', async()=>{
    const c=make(); let calls=0;
    globalThis.fetch=async()=>{calls++;return {ok:false,status:422,json:async()=>({errors:{answer:['Periksa jawaban.']}})};};
    c.dirty=true; c.intent={action:'go',target:2}; await c.pump(); await c.pump();
    assert.equal(c.invalid,true); assert.equal(c.intent,null); assert.equal(c.dirty,true); assert.equal(c.flight,null); assert.equal(calls,1); cleanup(c);
});
