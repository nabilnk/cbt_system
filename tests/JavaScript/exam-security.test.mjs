import test from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const source=await readFile(new URL('../../resources/js/components/exam-autosave.js',import.meta.url),'utf8');
const {default:create}=await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
Object.defineProperty(globalThis,'navigator',{configurable:true,value:{onLine:true}});
globalThis.document={fullscreenElement:null,visibilityState:'visible'};
function make(){
    navigator.onLine=true; document.fullscreenElement=null; document.visibilityState='visible';
    return Object.assign(create(),{ready:true,remaining:100,attemptId:1,securityRequired:true,securityEpoch:0,
        securityEndpoint:'/security',csrf:'test',tick(){},pump(){this.pumps=(this.pumps||0)+1;}});
}
function arm(c){document.fullscreenElement={}; c.observeSecurity();}
function cleanup(c){clearTimeout(c.securityTimer);clearTimeout(c.debounce);clearTimeout(c.retry);}
function ack(opt,extra={}){const d=JSON.parse(opt.body);return {ok:true,status:200,json:async()=>({event_id:d.event_id,epoch:d.epoch,blocked:false,total:1,cycle:1,tolerance:2,counted:true,...extra})};}
test('initial gate does not count until fullscreen actually entered',()=>{
    const c=make();c.observeSecurity();assert.equal(c.securityLocked(),true);assert.equal(c.securityPending,null);
    arm(c);assert.equal(c.securityLocked(),false);cleanup(c);
});
test('one departure creates one event despite multiple browser signals',()=>{
    const c=make();arm(c);document.fullscreenElement=null;c.observeSecurity();const first=c.securityPending;
    document.visibilityState='hidden';c.observeSecurity();assert.equal(c.securityPending.event_id,first.event_id);assert.equal(c.securityLocked(),true);cleanup(c);
});
test('warning requires both ACK and fullscreen before resume',async()=>{
    const c=make();arm(c);document.fullscreenElement=null;c.observeSecurity();
    globalThis.fetch=async(_,opt)=>ack(opt); await c.sendSecurity();assert.equal(c.securityPending,null);assert.equal(c.securityLocked(),true);
    arm(c);assert.equal(c.securityLocked(),false);assert.equal(c.violationTotal,1);cleanup(c);
});
test('offline is not an event; pending retry keeps identical body',async()=>{
    const c=make();arm(c);navigator.onLine=false;await c.sendSecurity();assert.equal(c.securityPending,null);
    document.visibilityState='hidden';c.observeSecurity();const first=c.securityPending.event_id;await c.sendSecurity();assert.equal(c.securityPending.event_id,first);
    navigator.onLine=true;const bodies=[];globalThis.fetch=async(_,opt)=>{bodies.push(opt.body);if(bodies.length===1)throw Error('lost');return ack(opt);};
    await c.sendSecurity();await c.sendSecurity();assert.equal(bodies[0],bodies[1]);assert.equal(c.securityPending,null);cleanup(c);
});
test('blocked ACK locks UI without changing confirmed answer revision',async()=>{
    const c=make();c.revision=4;arm(c);document.fullscreenElement=null;c.observeSecurity();
    globalThis.fetch=async(_,opt)=>ack(opt,{blocked:true,total:3,cycle:3});await c.sendSecurity();assert.equal(c.securityBlocked,true);assert.equal(c.securityLocked(),true);assert.equal(c.fatal,true);assert.equal(c.revision,4);cleanup(c);
});
test('acknowledged page navigation is not a violation',()=>{
    const c=make();arm(c);c.leaving=true;document.fullscreenElement=null;document.visibilityState='hidden';c.observeSecurity();assert.equal(c.securityPending,null);cleanup(c);
});