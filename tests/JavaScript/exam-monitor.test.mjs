import test from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const source=await readFile(new URL('../../resources/js/components/exam-monitor.js',import.meta.url),'utf8');
const {default:examMonitor}=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));

const snapshot = (n=0) => ({session:{id:1,timezone:'Asia/Jakarta'},page:1,rows:[],summary:{completed:n},server_now:'2026-12-02T01:00:00+00:00'});
const success = next => ({ok:true,status:200,redirected:false,json:async()=>next});
function setup(fetcher, hidden=()=>false) {
    let seq=0; const jobs=new Map();
    const instance=examMonitor(snapshot(),'/poll',{fetcher,hidden,later:(fn,ms)=>{jobs.set(++seq,{fn,ms});return seq;},cancel:id=>jobs.delete(id)});
    return {instance,jobs};
}
test('successful poll replaces snapshot and schedules next update',async()=>{
    const {instance:m,jobs}=setup(async(url,opts)=>{assert.match(url,/^\/poll\?roster=1&page=1/);assert.equal(opts.credentials,'same-origin');assert.equal(opts.cache,'no-store');return success(snapshot(2));});
    m.init(); await m.refresh(); assert.equal(m.snapshot.summary.completed,2);assert.equal(m.stale,false);assert.equal([...jobs.values()][0].ms,5000);m.destroy();assert.equal(jobs.size,0);
});
test('overlapping refreshes are prevented',async()=>{
    let calls=0,release; const {instance:m}=setup(()=>{calls++;return new Promise(r=>release=r);});
    const pending=m.refresh(); await m.refresh(); assert.equal(calls,1);release(success(snapshot(1)));await pending;m.destroy();
});
test('403 and redirected responses clear displayed data and stop polling',async()=>{
    for(const r of [{ok:false,status:403,redirected:false},{ok:true,status:200,redirected:true}]){
        const {instance:m,jobs}=setup(async()=>r);await m.refresh();assert.equal(m.denied,true);assert.equal(m.snapshot,null);assert.equal(jobs.size,0);m.destroy();
    }
});
test('failed or wrong-session response preserves stale snapshot and backs off',async()=>{
    for(const f of [async()=>({ok:false,status:429}),async()=>success({...snapshot(),session:{id:2}})]){
        const {instance:m,jobs}=setup(f);await m.refresh();assert.equal(m.stale,true);assert.equal(m.snapshot.session.id,1);assert.equal([...jobs.values()][0].ms,10000);m.destroy();
    }
});
test('hidden page does not fetch and destroy aborts pending request',async()=>{
    let calls=0,signal,release,hide=true;const {instance:m,jobs}=setup((url,opts)=>{calls++;signal=opts.signal;return new Promise(r=>release=r);},()=>hide);
    await m.refresh();assert.equal(calls,0);hide=false;const pending=m.refresh();assert.equal(calls,1);m.destroy();assert.equal(signal.aborted,true);release(success(snapshot(9)));await pending;assert.equal(m.snapshot.summary.completed,0);assert.equal(jobs.size,0);
});

test('session changes discard stale response and keep applied filters and page on the next poll', async () => {
    const calls=[];
    const {instance:m}=setup((url,options)=>new Promise(resolve=>calls.push({url,signal:options.signal,resolve})));
    m.search='001';
    m.violations=true;
    m.applyFilters();
    m.selectSession('/poll/2',2);
    assert.equal(calls[0].signal.aborted,true);
    calls[0].resolve(success(snapshot(7)));
    await new Promise(setImmediate);
    assert.equal(m.snapshot,null);
    assert.match(calls[1].url,/^\/poll\/2\?roster=1&page=1&q=001&violations=1$/);
    const current={...snapshot(), session:{id:2}, page:1, last_page:2};
    calls[1].resolve(success(current));
    await new Promise(setImmediate);
    m.goToPage(2);
    calls[2].resolve(success({...current,page:2}));
    await new Promise(setImmediate);
    const refresh=m.refresh();
    assert.match(calls[3].url,/page=2&q=001&violations=1/);
    calls[3].resolve(success({...current,page:2}));
    await refresh;
    m.destroy();
});
