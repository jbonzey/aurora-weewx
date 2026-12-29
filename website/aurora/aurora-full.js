/* aurora/aurora-full.js
   Copyright (c) 2026 John Bonzey
   Part of Aurora for WeeWX. Free software under the GNU General Public License, version 3 or later (see LICENSE). It comes without any warranty.
   Version 0.7.1   29-Dec-2026
   Revision history
     0.7.1  29-Dec-2026  on the NOAA Radio page the "Phone version" button has a place of its own; it covered the Listen button
     0.5.0  28-Dec-2026  closes the "More" menu
     0.4.0  27-Dec-2026  joined with auburnweatherlive.com: webcam, snow and Station page behind settings, radar from NOAA
     0.3.0  27-Dec-2026  first version for any place */
/* the More menu closes after a choice, with Esc, and when somebody taps next to it */
document.addEventListener('click',function(e){var d=document.querySelector('.md[open]');if(d&&!(e.target.closest&&e.target.closest('.md summary')))d.removeAttribute('open');});
document.addEventListener('keydown',function(e){var d=e.key==='Escape'&&document.querySelector('.md[open]');if(d){d.removeAttribute('open');d.querySelector('summary').focus();}});
addEventListener('blur',function(){var d=document.querySelector('.md[open]'),f=document.activeElement;if(d&&f&&f.tagName==='IFRAME')d.removeAttribute('open');});
/* On phones: "Full site" lasts for that visit only, and every full page gets a button back to the phone version. Loaded in the <head> of every full page. */
(function(){if(!/iPhone|iPod|Windows Phone|Android.+Mobile/i.test(navigator.userAgent))return;
var B=(window.AURORA||{}).base||'/',K='aurorafull',P=B+'cell.php',t=0,nav='';try{t=+sessionStorage.getItem(K)||0;nav=(performance.getEntriesByType('navigation')[0]||{}).type||'';}catch(e){}
var fresh=function(){return Date.now()-t<18e5;},forget=function(){try{sessionStorage.removeItem(K);}catch(e){}};
if(t&&!fresh()&&(nav==='reload'||nav==='back_forward')){forget();location.replace(P);return;}
function mark(){t=Date.now();try{sessionStorage.setItem(K,t);}catch(e){}}mark();
setInterval(function(){if(!document.hidden)mark();},6e4);
document.addEventListener('visibilitychange',function(){if(document.hidden)mark();else if(!fresh()){forget();location.replace(P);}else mark();});
document.addEventListener('click',function(e){var a=e.target.closest&&e.target.closest('a[href]');if(a&&a.getAttribute('href')===B)a.href=B+'index.php?view=full';},true);
document.addEventListener('DOMContentLoaded',function(){var a=document.createElement('a');a.href=P;a.textContent='Phone version';a.style.cssText="position:fixed;right:12px;bottom:calc(12px + env(safe-area-inset-bottom));z-index:99;background:#19f0a0;color:#04122a;font:700 17px/1.2 'Exo 2','Segoe UI',sans-serif;padding:13px 18px;border-radius:99px;text-decoration:none;box-shadow:0 3px 14px #000a";a.onclick=forget;
var r=document.getElementById('rd');if(r){a.style.position='static';a.style.display='block';a.style.width='max-content';a.style.margin='0 0 14px auto';r.before(a);}else document.body.append(a);});})();
