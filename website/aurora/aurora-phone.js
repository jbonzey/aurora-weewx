/* The phone version. Uses the shared parts of aurora-pages.js (window.AW). Reads only.
   Copyright (c) 2026 John Bonzey
   Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
   Version 0.8.6   31-Dec-2026
   Revision history
     0.8.6  31-Dec-2026  how each sensor is doing, on the Station Status
     0.8.3  31-Dec-2026  the snow on the ground on the Station Status
     0.8.2  30-Dec-2026  no loose end like "Sunny and light" in the words of a day
     0.8.1  30-Dec-2026  the words of a day go with its picture; tonight has one number
     0.8.0  30-Dec-2026  the main screen has a line for each day instead of the small radar; snow with the time it was measured
     0.7.7  30-Dec-2026  one or two alerts stand on the small radar, more of them below it
     0.6.3  29-Dec-2026  a long list of alerts below the radar map stays in view: the map gets lower once, and then keeps still
     0.6.2  29-Dec-2026  the radar map no longer shakes and its list is never cut off; a snowfall report over 24 hours is no longer called today's snow
     0.6.1  28-Dec-2026  a line on Station Status for a sensor that is left out
     0.6.0  28-Dec-2026  snowfall for every station; readings that have been silent for 7 days are left out; an older USA extreme says so
     0.5.0  28-Dec-2026  "New station record"
     0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
     0.3.0  27-Dec-2026  first version for any place */
(function(){'use strict';
var A=window.AW;if(!A)return;
var $=function(i){return document.getElementById(i);},el=A.el,num=A.num,D=A.D,NO=A.NO,ROOT=A.B,BASE=A.B+'aurora/';

/* ---- live readings from the station, about every 9 seconds ---- */
var S={c:null,q:null,n:0,busy:false,tries:0},F=function(v){return v*1.8+32;};
function read(t){var a=t?t.trim().split(/\s+/):[];if(a[0]!=='12345'||a.length<165||!/^!!/.test(a[a.length-1])||+a[4]<-60)return null;
var c={t:F(a[4]),r:+a[5],d:F(a[72]),p:+a[6]>800?a[6]*.02953:null,w:a[2]*1.150779,g:a[140]*1.150779,b:A.dir(+a[3]),n:a[7]/25.4,x:a[10]/25.4*60,c:F(a[44]),th:F(a[46]),tl:F(a[47]),s:+a[29]*3600+ +a[30]*60+ +a[31],md:+a[36]+'/'+ +a[35]};
return ['t','r','w','g','n','s'].every(function(k){return isFinite(c[k]);})?c:null;}
/* wind chill and heat index the way the National Weather Service works them out; otherwise it feels like what it is */
function feels(c){var T=c.t,R=c.r,W=c.w;if(T<=50&&W>=3)return 35.74+.6215*T-35.75*Math.pow(W,.16)+.4275*T*Math.pow(W,.16);
if(T>=80&&R>=40)return -42.379+2.04901523*T+10.14333127*R-.22475541*T*R-.00683783*T*T-.05481717*R*R+.00122874*T*T*R+.00085282*T*R*R-.00000199*T*T*R*R;return T;}
var age=function(c){var p=A.local(),s=((p.hour*3600+p.minute*60+p.second-c.s)%86400+86400)%86400;return s>86000?0:s;};
var clk=function(s){var h=Math.floor(s/3600);return (h%12||12)+':'+A.p2(Math.floor(s/60)%60)+':'+A.p2(s%60)+(h<12?' am':' pm');};
function pull(){if(S.busy)return;S.busy=true;A.get(A.bust(ROOT+'clientraw.txt'),'text',7000).then(function(t){S.busy=false;var c=read(t);S.tries++;if(!c){S.n=9;tick();return;}if(S.c&&S.c.s===c.s){S.n=2;return;}S.q=S.c;S.c=c;S.n=9;show();tick();});}
function put(id,t){var e=$(id);if(!e||e.textContent===t)return;var had=e.textContent!==NO&&S.q;e.textContent=t;if(had){e.classList.remove('lit');void e.offsetWidth;e.classList.add('lit');}}
var BF=[1,4,8,13,19,25,32,39,47,55,64,73],BN=['Calm','Light air','Light breeze','Gentle breeze','Moderate breeze','Fresh breeze','Strong breeze','Near gale','Gale','Strong gale','Storm','Violent storm','Hurricane force'];
var LIVE={t:function(c){return num(c.t,1,D+'F');},r:function(c){return num(c.r,0,'%');},d:function(c){return num(c.d,1,D+'F');},p:function(c){return num(c.p,2,' inHg');},c:function(c){return num(c.c,1,D+'F');},w:function(c){return c.w<.5?'Calm':(c.b+' '+c.w.toFixed(0)+' mph').trim();},g:function(c){return num(c.g,0,' mph');},n:function(c){return num(c.n,2,' in');},b:function(c){var i=0,w=Math.round(c.w);while(i<12&&w>=BF[i])i++;return i+', '+BN[i];}};
function show(){var c=S.c;put('nt',num(c.t,1,D));$('nt').classList.toggle('long',num(c.t,1).length>4);$('nhl').textContent='High '+num(c.th,1,D)+', low '+num(c.tl,1,D);feel();
rainRow();put('nw',c.w<.5?'Calm':(c.b+' '+c.w.toFixed(0)+' mph').trim());put('ng',num(c.g,0,' mph'));put('np',num(c.p,2)+(c.p?arrow:''));put('nr',num(c.r,0,'%'));
document.querySelectorAll('.nowt').forEach(function(e){e.textContent=num(c.t,1,D);});
document.querySelectorAll('[data-live]').forEach(function(e){if(LIVE[e.dataset.live])e.textContent=LIVE[e.dataset.live](c);});}
var sky='',arrow='',storm=null;
/* rain yesterday and storm total, worked out like the rain tile on the main page. The tables are up to 5 minutes behind, and just after midnight they still belong to the day before */
function rain2(){var c=S.c;if(!c||!G)return [NO,NO,null];var R=(G.groups.filter(function(g){return g[0]==='Rain';})[0]||[0,[]])[1],V=function(x){x=parseFloat(x);return isFinite(x)?x:null;},W=function(n){return V((R.filter(function(r){return r[0]===n;})[0]||[])[1]);},
P=function(ms){return new Intl.DateTimeFormat('en-US',{timeZone:A.C.tz,month:'numeric',day:'numeric'}).format(new Date(ms));},f=function(v){return v===null?NO:Math.max(0,v).toFixed(2)+' in';},at=(G.time-1)*1e3,t=W('Today'),y=W('Yesterday'),s=V(G.phone&&G.phone.storm),o=[null,null];
if(P(at)===c.md)o=[y,s===null?null:s+(t===null?0:Math.max(0,c.n-t))];else if(P(at+864e5)===c.md)o=[t,s===null?null:s+c.n];return [f(o[0]),f(o[1]),o[1]];}
/* rain or snow: when there is snow from the spotters or the airport, the bigger of the two for this storm takes the three places, and the other gets a small line. A little snow melting in the rain gauge is not shown. Same rules as the tile on the main page */
function rainRow(){var c=S.c;if(!c)return;var s=storm,r=rain2(),R=Math.max(r[2]||0,(s&&s.wet||0)+c.n),big=!!s&&+s.inches>R,a=$('nn').parentNode,x='',i=function(v){return v===null?NO:v==='TBD'?v:v+' in';};
a.firstChild.textContent=big?(s.n1==='today'?'Snow today ':'Snow '):'Rain today ';a.setAttribute('href',big?'#snow':'#rain');a.classList.toggle('snowy',big);$('rainbar').setAttribute('href',big?'#snow':'#rain');$('rnl').textContent=big?'Snow yesterday ':'Rain yesterday ';
put('nn',big?i(s.today):num(c.n,2,' in'));put('rnyest',big?i(s.yest):r[0]);put('rnstorm',big?i(s.sum):r[1]);
if(big)x=s.say+(R-s.inches/10>=.25?' Rain gauge this storm '+R.toFixed(2)+' in.':'');
if(s&&!big)x='\u2744\uFE0E '+s.line;
$('rnx').textContent=x;$('rnx').hidden=!x;}
/* today's station records, worked out by aurora-data.php. Gone at midnight, also when nothing new comes in */
var RX='';function recs(){var R=G&&G.records,today=new Intl.DateTimeFormat('en-CA',{timeZone:A.C.tz,year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date()),L=R&&R.day===today&&Array.isArray(R.list)?R.list:[],x=JSON.stringify(L);if(x===RX)return;RX=x;
var C={hi:'#ff7a70',lo:'#a9c8ff',rain:'#6fdcff',gust:'#ffb27a'},s=L.filter(function(r){return !r.big;}),h=$('nrec').parentNode;
$('nrec').replaceChildren.apply($('nrec'),s.map(function(r){return el('div',{style:'--b:'+C[r.kind]},el('b',{text:r.line}),r.sub);}));h.style.setProperty('--nb',s.length?C[s[0].kind]:'transparent');
$('bigr').replaceChildren.apply($('bigr'),L.filter(function(r){return r.big;}).map(function(r){return el('div',{},el('b',{text:r.v}),el('strong',{text:r.line}),el('p',{},r.at,el('br'),'Was '+r.old));}));
[['nn','rain'],['ng','gust']].forEach(function(p){$(p[0]).parentNode.classList.toggle('rec',L.some(function(r){return r.kind===p[1];}));});}
function feel(){var c=S.c;if(!c)return;$('nfl').textContent='Feels like '+num(feels(c),0,D)+(c.x>=.0005?'. Raining, '+c.x.toFixed(2)+' in per hour':sky?'. '+sky:'');}
function tick(){var c=S.c,a=c?age(c):0,late=a>120,no=!c&&S.tries>0,L=$('lv');L.className='lv'+(late||no?' late':'');$('ls').textContent=no?'No signal':late?'Delayed':c?'Live':'Connecting';
$('lt').textContent=no?'trying again':!c?'':late?'last reading '+(a<5400?Math.round(a/60)+' min ago':'at '+clk(c.s)):clk(c.s);$('ln').textContent=c&&!late?'next in '+Math.max(S.n,0):'';$('lb').style.width=(c&&!late?(9-Math.min(9,Math.max(S.n,0)))/9*100:0)+'%';
document.querySelectorAll('.hd a').forEach(function(e){e.className=late||no?'late':'';});}
setInterval(function(){if(document.hidden)return;S.n--;tick();if(S.n<=0){pull();recs();}},1000);pull();tick();

/* ---- headline, five days and alerts, from the same file as the main page ---- */
var KIND={rain:['rain',1],mix:['rain and snow',1],ice:['ice',1],sun:['sunny',1],clear:['clear',0],partnight:['partly cloudy',0],part:['partly cloudy',1],cloud:['cloudy',1],snow:['snow',1],storm:['thunderstorm',1],fog:['fog',1]},COL=['#c0a5ff','#6fdcff','#ff9adb','#ffe07a','#6ff5c0'];
function ends(t){var d=new Date(t),z=A.tz(d,{hour:'numeric',minute:'2-digit'}).replace(':00','').replace(' AM',' am').replace(' PM',' pm'),n=A.tz(Date.now(),{dateStyle:'short'})===A.tz(d,{dateStyle:'short'});return ' until '+z+(n?'':' '+A.tz(d,{weekday:'short'}));}
/* a few words for one day: "A slight chance of light snow before 1pm, then mostly cloudy" -> "Slight chance of snow" */
function brief(t,k){t=t.replace(/[,.;].*$/,'').replace(/\s+(then|before|after|between|until|into|from|during|through|this|early|late|mainly|with|when|in the|at|on|near|over)\b.*$/i,'').replace(/,?\s+(?:and|but)(?:\s+(?:an?|the|light))?$/i,'').replace(/,? and (?:an? )?(?:high|low)\b.*$/i,'').replace(/^an? /i,'').replace(/\b(light|isolated|scattered|patchy|areas of|areas) /ig,'').replace(/showers and thunderstorms/i,'thunderstorms').replace(/\bchance (?!of\b)/i,'chance of ').trim().toLowerCase();
if(t.length<3||t.length>30)t=k;return t.charAt(0).toUpperCase()+t.slice(1);}
/* the words go with the picture: a snow cloud with "Partly sunny" becomes "Chance of snow" */
var WET=/rain|shower|drizzle|snow|flurr|sleet|\bice\b|icy|freez|wintry|storm|fog/i;function match(w,d,k){if(!/^(rain|mix|ice|snow|storm|fog)$/.test(d.kind)||WET.test(w))return w;
var m=/\bchance (?:of|for) (?:a |some |an? inch of )?((?:light |heavy |freezing |rain |snow |and |or |showers? |thunder)*(?:rain|snow|showers|sleet|ice|storms|thunderstorms|flurries|drizzle))\b/i.exec(d.brief||'')||/\bchance (?:of|for) ((?:light |heavy |freezing |rain |snow |and |or )*(?:rain|snow|showers|sleet|ice|storms|thunderstorms|flurries|drizzle))\b/i.exec(d.text||'');
w=m?'chance of '+m[1].toLowerCase().replace(/^light /,''):k;if(w.length>30)w=k;return w.charAt(0).toUpperCase()+w.slice(1);}
var HL=null,AL=null;function news(){A.get(A.bust(BASE+'headline.json')).then(function(w){var ok=w&&w.headline&&Array.isArray(w.cards)&&w.cards.length===5,bad=!ok||Date.now()-new Date(w.checked)>14*36e5;
if(!ok&&news.had)return;if(ok)news.had=1;HL=ok?w:null;news.tried=1;
$('nh').textContent=bad?'The forecast is not updating right now':w.headline;
$('five').replaceChildren.apply($('five'),bad?[]:w.cards.map(function(d,i){var k=KIND[d.kind]||['cloudy',1],nm=d.day&&d.hol?d.day+', '+d.hol:d.name,lo=d.low!=null?d.low:(/\blow (?:around |near |of |about )?(-?\d+)/i.exec(d.text||'')||[])[1],wd=match(brief(d.brief||(d.text||'').split('.')[0],k[0]),d,k[0]);if(/night/i.test(d.name||'')||!i&&+lo===+d.temp)lo=null;
return el('a',{href:'#forecast','aria-label':nm+', '+wd+(d.temp==null?'':', '+d.temp+' degrees')+(lo==null?'':', at night '+lo)},el('b',{text:nm,cls:nm.length<13?'sh':''}),A.icon(k[0],!!k[1],34),el('span',{text:wd}),el('strong',{text:d.temp==null?NO:d.temp+D,style:'color:'+COL[i]}),el('small',{text:lo==null?'':lo+D}));}));bars();});}
/* watches and warnings: the WeeWX computer's list, or a newer one from aurora-alerts.php, which asks the Weather Service when the saved lists are over 2 minutes old */
function warn(){A.get(A.bust(BASE+'aurora-alerts.php'),'json',20000).then(function(d){if(d&&d.ok&&Array.isArray(d.alerts)){AL=d;bars();}});}
function bars(){if(!AL&&!news.tried)return;var n=Date.now(),box=$('als'),w=AL&&!(HL&&HL.alerts_checked&&new Date(HL.alerts_checked)>new Date(AL.checked))?{alerts:AL.alerts,alerts_checked:AL.checked}:HL;
var L=w?(w.alerts||[]).filter(function(a){return !a.ends||+new Date(a.ends)>n;}):[],old=!w||!w.alerts_checked||n-new Date(w.alerts_checked)>54e5,rank=function(a){return /Warning/.test(a.event)?0:/Watch/.test(a.event)?1:2;},max=L.length>3?2:3;
/* a watch is left out while a warning of the same kind is out. The Forecast page shows both */
var kind=function(a){return a.event.replace(/ (Watch|Warning)$/,'').replace(/^Flash /,'');},W=L.filter(function(a){return / Warning$/.test(a.event);}).map(kind);L=L.filter(function(a){return !/ Watch$/.test(a.event)||W.indexOf(kind(a))<0;});max=L.length>3?2:3;
L.sort(function(a,b){return rank(a)-rank(b);});
box.className=L.length===2&&!old?'als pair':'als';box.replaceChildren.apply(box,L.slice(0,max).map(function(a){return el('a',{href:'#forecast',style:'background:'+['#c8102e;color:#fff','#ffbe85','#ffe07a'][rank(a)]},el('b',{text:a.event}),a.ends?ends(a.ends):'');}).concat(L.length>max?[el('a',{href:'#forecast',style:'background:#ffe07a'},el('b',{text:(L.length-max)+' more alerts'}))]:[],old?[el('a',{href:'#forecast',style:'background:#dfe6f2',text:'Weather alerts could not be checked lately'})]:[]));}
A.every(3e5,news);A.every(12e4,warn);
/* what the sky is doing, from the nearest airport */
if(A.C.airport)A.every(9e5,function(){A.nws('/stations/'+A.C.airport+'/observations/latest').then(function(d){var p=d&&d.properties;sky=p&&p.textDescription&&Date.now()-new Date(p.timestamp)<72e5?p.textDescription.replace(/ and /g,', ').replace(/\/.*/,''):'';feel();});});

/* ---- all the numbers ---- */
var SETS={temp:['Temperature','Humidity','Dew point','Wind chill','Heat index','Degree days','Station records','USA, past 24 hours'],rain:['Rain'],wind:['Wind'],baro:['Barometer'],snow:['Snow'],sky:['Sun','Moon','Air'],extra:['Extra sensors']},set='temp',G=null;
function kv(l,v,k){var b=el('b',{text:v==null||v===''?NO:v});if(k)b.dataset.live=k;return el('div',{cls:'kv'},el('span',{text:l}),b);}
/* a little graph the plugin draws; one that is not there is left out */
function stamp(p){var i=el('img',{cls:'stn',src:A.bust(ROOT+p[0]),alt:p[1]});i.onerror=function(){var s=i.parentNode;i.remove();if(s&&!s.querySelector('img'))s.remove();};return i;}
function nums(){return A.get(A.bust(BASE+'aurora-data.php'),'json',25000).then(function(d){if(!d||!d.ok)return;G=d;storm=d.storm||null;rainRow();recs();var b=d.groups.filter(function(g){return g[0]==='Barometer';})[0],t=b&&b[1][1]&&b[1][1][1]||'';arrow=/ris/i.test(t)?' \u2191':/fall/i.test(t)?' \u2193':'';if(S.c)$('np').textContent=num(S.c.p,2)+(S.c.p?arrow:'');if(d.phone&&d.phone.software)$('sw').textContent='WeeWX ('+d.phone.software+')';if(!$('v-numbers').hidden)table();});}
function table(){var x=$('nums');document.querySelectorAll('#v-numbers .pick a').forEach(function(a){if(a.hash==='#'+set)a.setAttribute('aria-current','true');else a.removeAttribute('aria-current');});
if(!G){x.replaceChildren(el('p',{cls:'panel q',text:nums.done?'These numbers are not coming through right now. Trying again.':'Loading...'}));return;}
var X=G.phone||{},out=[];SETS[set].forEach(function(n){var g=G.groups.filter(function(q){return q[0]===n;})[0];if(!g)return;var p=el('section',{cls:'panel'},el('h2',{text:/^USA/.test(n)?(G.usaday?'USA, '+G.usaday:'USA'):n})),R=g[1].map(function(r){return r[0]===''?null:[r[0],r[1],r[2]&&r[2]!=='place'&&r[2]!=='when'?r[2]:''];});
var up=null;g[1].forEach(function(r,i){if(r[0]!=='')up=R[i];else if(up)up[1]+=r[2]==='when'?' \u2013 '+r[1]:', '+r[1];});R=R.filter(Boolean);
if(n==='Temperature'){R.splice(2,0,['Since this time yesterday',X.day]);if(X.feels&&X.feels!=='--')R.splice(1,0,['It feels',X.feels]);}
if(n==='Snow'&&storm)R.unshift(['This storm',storm.sum==='TBD'?'TBD':storm.sum+' in']);
if(n==='Rain')R.splice(2,0,['Storm rain',X.storm]);
if(n==='Wind'&&X.bft)R.splice(2,0,['Beaufort',(X.bftn!=null?X.bftn+', ':'')+X.bft,'b']);
R.forEach(function(r){p.append(kv(r[0],r[1],r[2]));});out.push(p);});
var P={rain:[['dayrain.png','Rain each hour, last day'],['weekrain.png','Rain each day, last week']],wind:[['daywind.png','Wind and gusts, last day'],['weekwind.png','Wind and gusts, last week']]}[set];
if(P)out.push(el('section',{cls:'panel'},el('h2',{text:'Graphs'}),P.map(stamp)));
out.push(el('p',{cls:'foot',text:'The numbers marked Now'+(set==='wind'?', and the Beaufort number,':'')+' follow the station live. The rest refresh every 5 minutes.'}));x.replaceChildren.apply(x,out);if(S.c)show();}
A.every(3e5,function(){nums().then(function(){nums.done=1;if(!G&&!$('v-numbers').hidden)table();});});

/* ---- radar and maps ---- */
var map='radar';function maps(){document.querySelectorAll('#v-radar .pick button').forEach(function(b){b.setAttribute('aria-pressed',String(b.dataset.k===map));});var x=$('maps');
if(map==='radar'){if(x.dataset.k!=='radar'){var f=el('iframe',{id:'bigmap',title:'Moving radar map',allow:'fullscreen; geolocation'}),lk=function(t,u){return el('a',{href:u,target:'_blank',rel:'noopener',text:t});};
/* the map keeps one height (M), measured once when the alerts are in; only the frame grows or shrinks with the list below the map. A list that would run past the room there was (C) gets it from the map, but the map never takes it back, so this can't go to and fro. When the list took its room from the map, the two pushed each other and the map shook */
f.onload=function(){try{var d=f.contentDocument,w=d.defaultView,P=['al','ctl','key'].map(function(i){return d.getElementById(i);}),wr=d.getElementById('wrap'),M=0,W=0,C=0,
grow=function(){if(!f.clientHeight)return;var h=0,c=P[1].offsetHeight,n=w.innerWidth;P.forEach(function(e){h+=e.getBoundingClientRect().height;});if(!c||n!==W)M=0;W=n;
if(!M){f.style.height=f.style.minHeight=wr.style.flex='';if(!c)return;if(h>159)f.style.minHeight=Math.ceil(201+h)+'px';if(!P[0].textContent||P[0].textContent.indexOf('Checking for')>=0)return;C=f.clientHeight;M=Math.max(201,Math.floor(C-h));}else if(M+h>C)M=Math.min(M,Math.max(201,Math.floor(C-h)));
wr.style.flex='0 0 '+M+'px';f.style.minHeight='0';f.style.height=Math.ceil(M+h)+'px';};
if(w.ResizeObserver){var o=new w.ResizeObserver(grow);o.observe(P[0]);o.observe(P[1]);}grow();}catch(e){}};
f.src=ROOT+'aurora-radar/map.php?phone=1&v='+Date.now();
x.replaceChildren(f,el('p',{cls:'capt'},'The pink dot is '+A.C.town+'. Tap inside a colored border to see the alert.'),el('p',{cls:'capt cred'},'Radar: ',lk('NOAA','https://www.nssl.noaa.gov/projects/mrms/'),'. Map: ',lk('OpenFreeMap','https://openfreemap.org'),', © ',lk('OpenMapTiles','https://www.openmaptiles.org/'),', data from ',lk('OpenStreetMap','https://www.openstreetmap.org/copyright'),'.'));}}
else x.replaceChildren.apply(x,A.MAPS[map].map(function(p){var u=A.bust(p[0]),i=el('img',{cls:'pic',alt:p[1],src:u}),c=el('p',{cls:'capt',text:p[1]+'. Tap the picture for a bigger one.'}),a=el('a',{href:u,target:'_blank',rel:'noopener'},i);i.style.background='#fff';i.onerror=function(){a.remove();c.textContent=p[1]+': this picture is not available right now.';};return el('div',{},a,c);}));x.dataset.k=map;}
document.querySelectorAll('#v-radar .pick button').forEach(function(b){b.onclick=function(){map=b.dataset.k;maps();};});

/* ---- webcam ---- */
function cam(){if(!$('cam')||document.hidden||$('v-webcam').hidden)return;$('cam').src=A.bust(A.C.webcam);var v=$('lapse');if(v&&!v.src)v.src=A.C.video+'?v='+new Date().toISOString().slice(0,10);}
setInterval(cam,12e4);

/* ---- station status: only what this station has, as on the Station page ---- */
function status(){if($('v-status').hidden||document.hidden)return;A.get(A.bust(BASE+'aurora-data.php?p=station'),'json',25000).then(function(d){var x=$('stat');if(!d||!d.ok||!d.top){if(!x.querySelector('.kv'))A.sorry('stat','The station status is not coming through right now.');return;}
var g=function(ok,t){return el('span',{cls:ok?'good':'badv',text:t});},rx=function(v){return v==null?NO:g(v>80,num(v,1,'%'));},ct=function(v){return v==null?NO:g(!(v>0),String(v));},line=function(l,v){return el('div',{cls:'kv'},el('span',{text:l}),el('b',{},v==null?NO:v));},P=['24hr','48hr','72hr','Week','Month','6 Months'];
var ev=function(l,v,f){return el('div',{cls:'ev'},el('h3',{text:l}),el('p',{},P.filter(function(p){return p in v;}).map(function(p){return el('span',{},p+': ',f(v[p]));})));};
x.replaceChildren(el('section',{cls:'panel'},d.top.map(function(r){return line(r[0],r[1]);}),A.versions(d,line,true),d.snow?line('Snowfall',A.SN(d.snow)):'',d.ground?line('Snow on the ground',A.SN(d.ground)):'',(d.silent||[]).map(function(s){return line(s[0],A.SN(s[1]));}),d.isslabel?line(d.isslabel,d.iss==null?null:g(d.iss==='OK',d.iss)):''),
(d.watch||[]).length?el('section',{cls:'panel'},el('h2',{text:'Sensors'}),d.watch.map(function(w){return el('div',{cls:'co'},el('b',{text:w[0]}),A.SN(A.watchOf(w)),el('small',{},el('span',{text:'Last: '+A.watchLast(w)}),el('span',{text:w[3]+'%'+(w[4]?', out '+w[4]+(w[4]===1?' time':' times'):' of 24 hours')})));})):'',
el('section',{cls:'panel'},el('h2',{text:'Component'}),d.files.map(function(f){return el('div',{cls:'co'},el('b',{text:f[0]}),g(f[1],f[1]?'Current':'NOT Current'),el('small',{},el('span',{text:'Age '+(f[2]==null?NO:f[2])}),el('span',{text:f[3]==null?NO:f[3]})));}),el('p',{cls:'q',style:'font-size:15px;padding-top:6px',text:'Latest update time as of '+d.asof})),
d.low||d.events.length?el('section',{cls:'panel'},d.low?el('h2',{},'Reception Quality: ',rx(d.rx)):'',d.low?el('img',{cls:'stn',src:A.bust(ROOT+'rxcheck72h.png'),alt:'72-hour reception quality'}):'',d.low?ev('Lowest Reception Quality',d.low,rx):'',d.events.map(function(e){return ev(e[0],e[1],ct);})):'',
d.sensors.length?el('section',{cls:'panel'},el('h2',{text:A.C.sensors}),d.sensors.some(function(s){return s[1]!=null;})?el('p',{cls:'q',style:'font-size:15px',text:'(readings received, last 24 hrs) and now'}):'',d.sensors.map(function(s){return el('div',{cls:'kv'},el('span',{text:s[0]}),el('b',{},s[1]==null?'':g(s[1]>=99,+s[1].toFixed(2)+'%'),s[1]==null?'':'\u2003',s[2]==null?g(false,NO):s[2]));})):'',
d.qc.length?el('section',{cls:'panel'},el('h2',{text:'QC Checks'}),el('p',{cls:'q',style:'font-size:15px',text:'(bad readings caught before they reach the website)'}),d.qc.map(function(e){return ev(e[0],e[1],ct);})):'');});}
setInterval(status,6e4);

/* ---- which screen is showing ---- */
var started={},T={now:'now',radar:'radar',fronts:'radar',forecast:'forecast',more:'more',status:'status'};if($('v-webcam'))T.webcam='webcam';if($('v-radio'))T.radio='radio';if(!A.C.snow)delete SETS.snow;[['rain','rain'],['wind','wind'],['baro','baro']].forEach(function(k){if((A.C.off||[]).indexOf(k[0])>=0)delete SETS[k[1]];});if(!A.C.extra)delete SETS.extra;Object.keys(SETS).forEach(function(k){T[k]='numbers';});
function go(){var h=location.hash.slice(1);if(!T[h])h='now';var v=T[h];document.querySelectorAll('.view').forEach(function(x){x.hidden=x.id!=='v-'+v;});
var tab=/^(now|radar|forecast|webcam)$/.test(v)?v:'more';document.querySelectorAll('.tabs a').forEach(function(a){if(a.hash==='#'+tab)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current');});
scrollTo(0,0);if(v==='numbers'){set=h;table();}if(v==='radar'){map=h==='fronts'?'fronts':map==='fronts'?'radar':map;maps();}if(v==='webcam')cam();if(v==='status')status();if(v!=='webcam'&&$('lapse'))$('lapse').pause();
if(v==='forecast'&&!started.f){started.f=1;A.forecast();}}
addEventListener('hashchange',go);go();A.radio('#radio',function(){return location.hash==='#radio';});
var left=0;document.addEventListener('visibilitychange',function(){if(document.hidden){left=Date.now();return;}S.n=0;pull();warn();cam();status();if(Date.now()-left>24e4){news();nums();}});
})();
