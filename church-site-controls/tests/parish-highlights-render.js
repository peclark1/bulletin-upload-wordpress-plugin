/* Exercise the real front-end renderer with a minimal DOM and mock fetch. */
'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../assets/parish-highlights.js'),'utf8');
class Element {
  constructor(tag) { this.tagName=tag; this.className=''; this.children=[]; this.dataset={}; this.hidden=false; this.textContent=''; this.style={setProperty:(k,v)=>{this.style[k]=v;}}; }
  appendChild(node) { this.children.push(node); return node; }
  replaceChildren() { this.children=[]; }
  all(cls) {
    return this.children.flatMap(c=>[...(c.className.split(' ').includes(cls)?[c]:[]),...c.all(cls)]);
  }
  querySelector(sel) { return this.all(sel.slice(1))[0] || null; }
}
async function run({preview=false, item, deny=false, expired=false, badLink=false}) {
  const root=new Element('section');
  root.hidden=true;
  root.dataset={feed:'https://stpeterpr.org/wp-json/parish-highlights/v1/active',preview:'https://stpeterpr.org/wp-admin/admin-ajax.php'};
  const href='https://stpeterpr.org/'+(preview?'?csc_highlight_preview=1#csc-highlight-preview=test&nonce=test':'');
  const location=new URL(href);
  const docEvents={}, winEvents={};
  const document={documentElement:{clientWidth:1200},hidden:false,createElement:t=>new Element(t),querySelector:()=>root,addEventListener:(k,f)=>{docEvents[k]=f;}};
  const window={addEventListener:(k,f)=>{winEvents[k]=f;}};
  let fetchOptions;
  const fetch=async (url,options)=>{
    fetchOptions=options;
    return {ok:!deny,json:async()=>preview?{success:!deny,data:item}:{server_time:Date.now()/1000,items:[{...item,expires_at:Date.now()/1000+(expired?-30:3600)}]}};
  };
  vm.runInNewContext(source,{document,window,location,URL,URLSearchParams,fetch,Date,performance:{now:()=>0},setInterval:()=>1,setTimeout:()=>2,clearTimeout:()=>{}});
  await new Promise(resolve=>setImmediate(resolve));
  return {root,docEvents,winEvents,document,fetchOptions};
}
const item={title:'Advent & Christmas',eyebrow:'Celebrate the Season With Us',message:'Join us',schedule_title:'Christmas Mass Schedule',button_label:'View Full Advent & Christmas Schedule',url:'https://stpeterpr.org/weekly-events/',groups:[
  {occasion:'Christmas Eve',label:'Thursday, December 24',services:[{time:'4:00 PM',location:"St. Peter's"},{time:'8:00 PM',location:"St. Mary's"}]},
  {occasion:'Christmas Day',label:'Friday, December 25',services:[{time:'9:00 AM',location:"St. Peter's"}]}
]};
(async()=>{
  const a=await run({preview:true,item});
  assert.equal(a.root.hidden,false);
  assert.equal(a.fetchOptions.method,'POST');
  assert.equal(a.root.all('csc-highlight-preview-label').length,1);
  assert.deepEqual(a.root.all('csc-highlight-day-title').map(e=>e.textContent),['Christmas Eve • Thursday, December 24','Christmas Day • Friday, December 25']);
  assert.deepEqual(a.root.all('csc-highlight-time').map(e=>e.textContent),['4:00 PM','8:00 PM','9:00 AM']);
  assert.deepEqual(a.root.all('csc-highlight-services').map(e=>e.dataset.count),['2','1']);
  assert.equal(a.root.querySelector('.csc-highlight-link').textContent,item.button_label);
  assert.equal(a.root.style['--csc-highlight-viewport'],'1200px');
  a.document.documentElement.clientWidth=375; a.winEvents.resize();
  assert.equal(a.root.style['--csc-highlight-viewport'],'375px');
  a.document.hidden=true; a.docEvents.visibilitychange();
  assert.equal(a.root.hidden,true); assert.equal(a.root.children.length,0);
  const denied=await run({preview:true,item,deny:true});
  assert.equal(denied.root.hidden,true); assert.equal(denied.root.children.length,0);
  const legacy=await run({item:{title:'Old text highlight',message:'Original text',url:''}});
  assert.equal(legacy.root.hidden,false); assert.equal(legacy.root.all('csc-highlight-schedule').length,0);
  assert.equal(legacy.root.querySelector('.csc-highlight-message').textContent,'Original text');
  assert.equal(legacy.root.all('csc-highlight-preview-label').length,0);
  const expired=await run({item,expired:true});
  assert.equal(expired.root.hidden,true);
  const unsafe=await run({item:{...item,url:'javascript:alert(1)'}});
  assert.equal(unsafe.root.all('csc-highlight-link').length,0);
  console.log('Parish Highlights renderer: groups, legacy text, safe links, expiry and private preview passed.');
})().catch(error=>{console.error(error);process.exitCode=1;});
