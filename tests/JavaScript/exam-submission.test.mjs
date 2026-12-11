import test from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const source=await readFile(new URL('../../resources/js/components/exam-autosave.js',import.meta.url),'utf8');
const {default:create}=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
Object.defineProperty(globalThis,'navigator',{configurable:true,value:{onLine:true}});
let moved=[];
globalThis.window={location:{assign:url=>moved.push(url)}};
function make(){navigator.onLine=true;moved=[];
    const dialog={open:false,showModal(){this.open=true;},close(){this.open=false;}};
    return Object.assign(create(),{ready:true,remaining:100,attemptId:1,revision:2,csrf:'fixture',finishEndpoint:'/submit',completionUrl:'/completion',submitThreshold:200,$refs:{submitDialog:dialog}});}
function response(status='submitted'){return {ok:true,status:200,json:async()=>({attempt_id:1,status,redirect_url:'/completion'})};}
test('manual submit waits for saved answers and explicit confirmation',async()=>{
    const c=make();let calls=0;globalThis.fetch=async()=>{calls++;return response();};
    c.dirty=true;await c.finishExam();assert.equal(calls,0);c.dirty=false;
    c.flight={id:'pending'};await c.finishExam();assert.equal(calls,0);c.flight=null;
    c.openFinish();assert.equal(c.$refs.submitDialog.open,true);
    c.$refs.submitDialog.close();assert.equal(calls,0);
    c.openFinish();c.$refs.submitDialog.close();await c.finishExam();
    assert.equal(calls,1);assert.equal(c.finishDone,true);assert.deepEqual(moved,['/completion']);
});
test('minimum and blocking and active security gate disable manual submit',async()=>{
    const c=make();let calls=0;globalThis.fetch=async()=>{calls++;return response();};
    c.submitThreshold=99;await c.finishExam();c.submitThreshold=-1;await c.finishExam();
    c.submitThreshold=200;c.securityRequired=true;c.securityBlocked=true;await c.finishExam();assert.equal(calls,0);
});
test('timeout is explicit and allowed even blocked and pending',async()=>{
    const c=make();c.remaining=0;c.securityRequired=true;c.securityBlocked=true;c.dirty=true;
    globalThis.fetch=async(_,opt)=>{assert.deepEqual(JSON.parse(opt.body),{attempt_id:1,revision:2,intent:'timeout',confirm:1});return response('auto_submitted');};
    await c.finishExam(true);assert.equal(c.finishDone,true);assert.deepEqual(moved,['/completion']);
});
test('timeout closes the confirmation dialog and still submits automatically',async()=>{
    const c=make();c.openFinish();c.initial=0;c.anchor=performance.now();
    let complete;
    const sent=new Promise(resolve=>complete=resolve);
    globalThis.fetch=async(_,opt)=>{assert.equal(JSON.parse(opt.body).intent,'timeout');complete();return response('auto_submitted');};
    c.tick();await sent;
    assert.equal(c.$refs.submitDialog.open,false);
    assert.equal(c.finishTimeoutTried,true);
});
test('lost acknowledgement freezes manual editing and does not claim completion',async()=>{
    const c=make();globalThis.fetch=async()=>{throw new Error('lost');};await c.finishExam();
    assert.equal(c.finishDone,false);assert.equal(c.finishUncertain,true);assert.equal(c.locked(),true);assert.deepEqual(moved,[]);
});
test('offline or early timeout cannot send; duplicate in-flight submission is ignored',async()=>{
    const c=make();let calls=0;let release;globalThis.fetch=async()=>{calls++;return new Promise(r=>release=r);};
    await c.finishExam(true);assert.equal(calls,0);navigator.onLine=false;c.remaining=0;await c.finishExam(true);assert.equal(calls,0);
    navigator.onLine=true;const p=c.finishExam(true);await c.finishExam(true);assert.equal(calls,1);release(response('auto_submitted'));await p;
    await c.finishExam(true);assert.equal(calls,1);assert.deepEqual(moved,['/completion']);
});
