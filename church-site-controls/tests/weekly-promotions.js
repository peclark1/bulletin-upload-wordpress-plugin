'use strict';
const assert=require('node:assert/strict'), vm=require('node:vm'), fs=require('node:fs'), path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../assets/weekly-promotions.js'),'utf8');
class El {
  constructor(tag){this.tag=tag;this.children=[];this.hidden=false;this.dataset={};}
  append(...els){this.children.push(...els);}
  replaceChildren(...els){this.children=els;}
  get childNodes(){return this.children;}
  scrollIntoView(){this.scrolled=true;}
}
const item={anchor:'parish-promotion-11',title:'Emmaus <script>',image:{src:'https://site.test/preview.jpg',alt:'Flyer'},flyer_url:'https://site.test/event.pdf',event_when:'Tuesday',event_where:'St. Peter’s',description:'Join us'};
async function run(data,fail=false){
  const root=new El('div');root.dataset.feedUrl='https://site.test/feed';
  let request;
  const document={readyState:'complete',querySelectorAll:()=>[root],createElement:t=>new El(t),getElementById:id=>root.children.find(el=>el.id===id)};
  vm.runInNewContext(source,{document,window:{location:{hash:'#parish-promotion-11'}},URL,Date,Set,fetch:async(u,o)=>{request={u,o};if(fail)throw Error('offline');return {ok:true,json:async()=>data};}});
  await new Promise(r=>setImmediate(r));return {root,request};
}
(async()=>{
  const {root,request}=await run({mode:'managed',weekly_items:[item,item,{...item,anchor:'parish-promotion-12',flyer_url:'javascript:alert(1)'}]});
  assert.equal(root.hidden,false);assert.equal(root.children.length,1);
  const entry=root.children[0];assert.equal(entry.id,item.anchor);assert.equal(entry.scrolled,true);
  assert.equal(entry.children[0].textContent,item.title);
  assert.equal(entry.children[2].href,item.flyer_url);
  assert.equal(entry.children[2].children[0].src,item.image.src);
  assert.equal(request.o.cache,'no-store');assert.ok(request.u.includes('_csc_weekly='));
  for(const data of [{mode:'demo',weekly_items:[item]},{mode:'managed',weekly_items:[]},{mode:'off'}]) assert.equal((await run(data)).root.hidden,true);
  assert.equal((await run({mode:'managed',weekly_items:[item]},true)).root.hidden,true);
  console.log('Weekly flyer rendering: safe links, PDF original, no-store, anchor, dedupe and fail-closed behavior passed.');
})().catch(e=>{console.error(e);process.exitCode=1;});
