// Heartbeat is advisory; it never changes answer payloads or creates violation reports.
export default function examHeartbeat(endpoint, attemptId, csrf, deps={}) {
    return {
        busy:false, stopped:false, timer:null, controller:null, notice:'', onlineHandler:null,
        async poll() {
            if(this.stopped || this.busy) return;
            if(!(deps.online??(()=>navigator.onLine))()){this.notice='Sinyal belum terkirim.';this.schedule();return;}
            this.busy=true; this.controller=new AbortController();
            const timeout=setTimeout(()=>this.controller?.abort(),10000);
            try {
                const r=await (deps.fetcher??fetch)(endpoint,{method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',
                    headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},
                    body:JSON.stringify({attempt_id:attemptId}),signal:this.controller.signal});
                if(this.stopped)return;
                if([401,403,404,409,419,422].includes(r.status)) {
                    this.stopped=true; this.notice='Akses atau waktu telah berubah. Periksa status dari server.';
                    this.$dispatch?.('exam-heartbeat-denied'); return;
                }
                if(!r.ok)throw new Error('heartbeat');
                const a=await r.json(); if(this.stopped)return;
                if(a.attempt_id!==attemptId || !['practice','in_progress'].includes(a.status) || typeof a.blocked!=='boolean' || !Number.isInteger(a.epoch)
                    || !Number.isInteger(a.remaining_seconds) || a.remaining_seconds<0 || !Number.isInteger(a.submit_threshold)
                    || !Number.isFinite(Date.parse(a.deadline_at)) || !Number.isFinite(Date.parse(a.seen_at)))throw new Error('invalid heartbeat');
                this.notice='Sinyal komunikasi diterima.'; this.$dispatch?.('exam-heartbeat',a);
            }catch(_){if(!this.stopped)this.notice='Sinyal belum dikonfirmasi.';}
            finally {clearTimeout(timeout);this.controller=null;this.busy=false;if(!this.stopped)this.schedule();}
        },
        schedule(){(deps.cancel??clearTimeout)(this.timer);this.timer=(deps.later??setTimeout)(()=>this.poll(),20000);},
        init(){this.onlineHandler=()=>{(deps.cancel??clearTimeout)(this.timer);void this.poll();};window.addEventListener('online',this.onlineHandler);void this.poll();},
        destroy(){this.stopped=true;(deps.cancel??clearTimeout)(this.timer);this.controller?.abort();if(this.onlineHandler)window.removeEventListener('online',this.onlineHandler);}
    };
}