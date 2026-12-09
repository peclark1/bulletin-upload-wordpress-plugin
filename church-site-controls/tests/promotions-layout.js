/* Real renderer tests using a small DOM fixture. */
'use strict';
const assert=require('node:assert/strict'), vm=require('node:vm'), fs=require('node:fs'), path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../assets/promotions-preview.js'),'utf8');
class El {
  constructor(tag) {
    this.tag=tag;this.className='';this.children=[];this.dataset={};this.attrs={};this.hidden=false;this.inert=false;this.textContent='';
    this.classList={add:x=>this.classList.toggle(x,true),toggle:(x,on)=>{const c=new Set(this.className.split(' ').filter(Boolean));on?c.add(x):c.delete(x);this.className=[...c].join(' ');}};
  }
  appendChild(n){this.children.push(n);return n;}
  replaceChildren(...nodes){this.children=nodes;}
  get childElementCount(){return this.children.length;}
  setAttribute(k,v){this.attrs[k]=v;}
  removeAttribute(k){delete this.attrs[k];}
  querySelectorAll(sel){const cls=sel.slice(1);return this.children.flatMap(c=>[...(c.className.split(' ').includes(cls)?[c]:[]),...c.querySelectorAll(sel)]);}
  querySelector(sel){return this.querySelectorAll(sel)[0]||null;}
  closest(){return null;}
  addEventListener(){}
}
const item=(i)=>({title:'Event '+i,event_when:'Wednesday at 6 PM',event_where:'St. Peter’s',description:'Join us!',image:{src:'https://stpeterpr.org/poster.jpg',alt:'Poster'},info_url:'https://stpeterpr.org/?page_id=3636',info_label:'More Information',signup_url:'',signup_label:'Sign Up'});
async function run(n,presentation,preview=false,denied=false){
  const root=new El('section');root.dataset={mode:'managed',interval:'7000',feedUrl:'https://stpeterpr.org/wp-json/parish-promotions/v1/carousel',previewEndpoint:'https://stpeterpr.org/wp-admin/admin-ajax.php'};
  const location=new URL('https://stpeterpr.org/'+(preview?'?csc_promo_preview=1#csc-promo-nonce=example':''));
  const document={hidden:false,querySelector:()=>root,createElement:t=>new El(t),addEventListener(){}};
  const window={location,matchMedia:()=>({matches:true,addEventListener(){}}),addEventListener(){},setInterval:()=>1,clearInterval(){}};
  const items=Array.from({length:n},(_,i)=>item(i+1));
  const requests=[];
  const fetch=async(url,opts)=>{requests.push(opts.method||'GET');return opts.method==='POST'?{ok:!denied,json:async()=>({success:!denied,data:{mode:'managed',presentation:'cards',items}})}:{ok:true,json:async()=>({mode:'managed',presentation,items})};};
  vm.runInNewContext(source,{document,window,URL,URLSearchParams,fetch,Date,AbortController});
  await new Promise(resolve=>setImmediate(resolve));
  return {root,requests};
}
(async()=>{
  const empty=await run(0,'cards');assert.equal(empty.root.hidden,true);
  for(const n of [1,2,3]){
    const {root}=await run(n,'cards');assert.equal(root.dataset.presentation,'cards');
    assert.equal(root.querySelector('.csc-promo-stage').dataset.count,String(n));
    assert.equal(root.querySelectorAll('.csc-promo-title').length,n);
    assert.equal(root.querySelectorAll('.csc-promo-when').length,n);
    assert.equal(root.querySelectorAll('.csc-promo-action').length,n);
    assert.equal(root.querySelectorAll('.csc-promo-controls').length,0);
    assert.ok(root.querySelectorAll('.csc-promo-slide').every(s=>!s.inert));
  }
  const four=(await run(4,'cards')).root;assert.equal(four.dataset.presentation,'enhanced-carousel');
  assert.equal(four.querySelectorAll('.csc-promo-title').length,4);
  assert.equal(four.querySelectorAll('.csc-promo-dot').length,4);
  assert.ok(four.querySelector('.csc-promo-pause'));
  const legacy=(await run(2,'legacy')).root;assert.equal(legacy.dataset.presentation,'legacy');
  assert.equal(legacy.querySelectorAll('.csc-promo-title').length,0);
  assert.ok(legacy.querySelector('.csc-promo-controls'));
  const privateView=await run(2,'legacy',true);assert.deepEqual(privateView.requests,['POST']);
  assert.equal(privateView.root.dataset.presentation,'cards');assert.ok(privateView.root.querySelector('.csc-promo-private-label'));
  const anonymous=await run(2,'legacy',true,true);assert.deepEqual(anonymous.requests,['POST','GET']);
  assert.equal(anonymous.root.dataset.presentation,'legacy');assert.equal(anonymous.root.querySelector('.csc-promo-private-label'),null);
  console.log('Promotion layout: counts 0–4, legacy, authenticated preview and anonymous fallback passed.');
})().catch(e=>{console.error(e);process.exitCode=1;});
