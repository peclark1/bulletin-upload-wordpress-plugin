'use strict';
// Exercise the shipped client script with a minimal DOM and controlled timers.
// This tests the visibility/layout state, not Kadence's rendered geometry.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname,'../assets/parish-alerts.js'),'utf8');
const wait = () => new Promise(resolve => setImmediate(resolve));
function harness({preview=false,publicOn=true,items=[],fail=false}={}) {
    const makeNode = () => ({
        children:[],dataset:{},hidden:false,className:'',textContent:'',
        append(...children) { this.children.push(...children); },
        replaceChildren(...children) { this.children=children; }
    });
    const root = makeNode();
    root.hidden=true;
    root.dataset={public:publicOn?'1':'0',feed:'/wp-json/parish-alerts/v1/active',previewEndpoint:'/wp-admin/admin-ajax.php'};
    const classes=new Set(), listeners={}, timers=new Map();
    let serial=0, clock=0, count=0;
    const document={
        hidden:false,
        documentElement:{classList:{toggle(name,enabled){if(enabled)classes.add(name);else classes.delete(name);}}},
        getElementById(id){return id==='csc-parish-alerts'?root:null;},
        createElement:makeNode,createDocumentFragment:makeNode,
        addEventListener(name,fn){listeners[name]=fn;}
    };
    const window={addEventListener(name,fn){listeners[name]=fn;}};
    const location={origin:'https://stpeterpr.org',href:'https://stpeterpr.org/',
        hash:preview?'#csc-alert-preview=sample&nonce=sample':''};
    const fetch=async()=>{
        count++;
        if(fail)throw Error('network failed');
        return {ok:true,json:async()=>preview?{success:true,data:items[0]}:
            {server_time:Math.floor(Date.now()/1000),items,policy_url:''}};
    };
    vm.runInNewContext(source,{document,window,location,fetch,URL,URLSearchParams,AbortController,
        performance:{now:()=>clock},Date,Math,
        setTimeout:(fn,ms)=>{const id=++serial;timers.set(id,{fn,ms});return id;},
        clearTimeout:id=>timers.delete(id)});
    return {root,classes,listeners,document,timers,fail:()=>{fail=true;},setClock:value=>{clock=value;},requests:()=>count,
        visible:()=>classes.has('csc-alert-visible')&&!root.hidden};
}
(async()=>{
    const item={category:'cancellation',title:'Sample',message:'Private test',expires_at:Math.floor(Date.now()/1000)+10};
    const disabled=harness({publicOn:false,items:[item]});
    await wait();
    assert.equal(disabled.requests(),0);
    assert.equal(disabled.visible(),false);
    const empty=harness();
    await wait();
    assert.equal(empty.visible(),false);
    assert.equal(empty.classes.size,0);
    const preview=harness({preview:true,publicOn:false,items:[item]});
    await wait();
    assert.equal(preview.visible(),true);
    assert.match(preview.root.children[0].textContent,/PRIVATE PREVIEW/);
    assert.equal(preview.root.children[1].children[0].className,'csc-alert-inner');
    preview.document.hidden=true;
    preview.listeners.visibilitychange();
    assert.equal(preview.visible(),false);
    assert.equal(preview.classes.size,0);
    assert.equal(preview.root.children.length,0);
    const denied=harness({preview:true,publicOn:false,items:[item],fail:true});
    await wait();
    assert.equal(denied.visible(),false);
    assert.equal(denied.classes.size,0);
    const active=harness({items:[item]});
    await wait();
    assert.equal(active.visible(),true);
    assert.equal(active.root.children[0].children[0].children[0].className,'csc-alert-inner');
    const expiry=[...active.timers.values()].find(timer=>timer.ms<30000);
    assert.ok(expiry,'expiry timer is scheduled');
    active.setClock(20000);
    expiry.fn();
    assert.equal(active.visible(),false);
    assert.equal(active.classes.size,0);
    const outage=harness({items:[item]});
    await wait();
    assert.equal(outage.visible(),true);
    outage.fail();
    const refresh=[...outage.timers.values()].find(timer=>timer.ms===30000);
    refresh.fn();
    await wait();
    assert.equal(outage.visible(),false);
    assert.equal(outage.classes.size,0);
    console.log('Parish alert visibility and layout state tests passed.');
})().catch(err=>{console.error(err);process.exitCode=1;});
