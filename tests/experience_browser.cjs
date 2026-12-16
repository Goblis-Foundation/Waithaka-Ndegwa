'use strict';
const {chromium}=require('playwright');
const fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({headless:true});let checks=0;const errors=[];
 function check(ok,why){if(!ok)throw new Error(why);checks++;}
 await require('./reader_tools_browser.cjs')(browser,check);
 await require('./portal_picker_browser.cjs')(browser,check);
 const context=await browser.newContext({viewport:{width:1440,height:1000}});await context.route('**/*',route=>route.request().url().startsWith('http://127.0.0.1:8125/')?route.continue():route.abort());
 const page=await context.newPage();page.on('pageerror',e=>errors.push(e.message));
 await page.goto('http://127.0.0.1:8125/promote.html');await page.waitForSelector('[data-promote-navigation]:not([hidden])');
 check(await page.locator('[data-promote-step]:visible').count()===1,'Only the active promotion step is shown');
 await page.locator('[data-promote-next]').click();await page.locator('[name=organisation]').fill('Fixture enterprise');await page.locator('[name=title]').fill('A useful service');await page.locator('[name=summary]').fill('A clear, factual summary.');await page.locator('[name=description]').fill('Private fixture details, no real client.');
 await page.locator('[data-promote-next]').click();check(await page.locator('[data-promote-step="1"]').isVisible(),'Suitability acknowledgement prevents advancing');
 await page.locator('[name=suitability_ack]').check();await page.locator('[data-promote-next]').click();await page.locator('[name=purchase_url]').fill('https://example.org/enquire');await page.locator('[data-promote-next]').click();
 check(await page.locator('[name=country]').inputValue()==='Kenya','Country defaults to Kenya');check(await page.locator('[name=phone_code]').inputValue()==='+254','Calling code defaults to +254');check(await page.locator('[name=county]').isVisible()&&await page.locator('[name=region]').isDisabled(),'Kenyan location controls are active');
 await page.locator('[name=county]').selectOption('Nyeri');await page.locator('[name=sub_county]').fill('Kieni');await page.locator('[name=city]').fill('Endarasha');await page.locator('[name=phone]').fill('0718751696');
 await page.locator('[name=country]').selectOption('Uganda');check(await page.locator('[name=county]').isDisabled()&&await page.locator('[name=region]').isVisible(),'Changing country swaps active location fields');check(await page.locator('[name=phone_code]').inputValue()==='+254','Phone code is not silently changed by residence');
 await page.locator('[name=country]').selectOption('Kenya');await page.locator('[name=client_name]').fill('Fixture <img src=x onerror=alert(1)>');await page.locator('[name=client_email]').fill('fixture@example.org');await page.locator('[data-promote-next]').click();
 const review=await page.locator('[data-promote-review]').innerText();check(review.includes('Nyeri')&&review.includes('Endarasha')&&review.includes('+254'),'Review includes the actually entered private contact details');check(await page.locator('[data-promote-review] img').count()===0,'Review never interprets client HTML');
 await page.locator('[data-promote-go="3"]').first().click();check(await page.locator('[name=sub_county]').inputValue()==='Kieni','Back navigation retains details');
 const output=process.env.EXPERIENCE_EVIDENCE_DIR;if(output)fs.mkdirSync(output,{recursive:true});
 for(const width of [360,390,768,1440]){await page.setViewportSize({width,height:1000});check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2),'Promotion fits '+width+'px');}
 if(output)await page.screenshot({path:output+'/promotion-contact.png',fullPage:true});
 await page.goto('http://127.0.0.1:8125/explore.html');await page.waitForSelector('[data-ux-intents]:not([hidden])');check(await page.locator('[data-ux-journey]:visible').count()===5,'All five journeys initially available');await page.locator('[data-ux-intent=promote]').click();check(await page.locator('[data-ux-journey]:visible').count()===1,'Journey chooser filters by intent');await page.locator('[data-ux-intent=all]').click();check(await page.locator('[data-ux-journey]:visible').count()===5,'All journeys can be restored');if(output)await page.screenshot({path:output+'/explore-mobile.png',fullPage:true});
 await page.goto('http://127.0.0.1:8125/workspace.html');await page.waitForSelector('.ux-command-button');await page.keyboard.press('Control+k');check(await page.locator('dialog[open]').count()===1,'Keyboard opens workspace search');await page.locator('dialog[open] input').fill('SEO');check((await page.locator('.ux-command-results').innerText()).includes('SEO publishing checks'),'Workspace search uses actual destinations');await page.keyboard.press('Escape');
 await page.locator('[name=field0]').fill('<script>window.BAD=true</script>');await page.locator('.ux-form-assist .ux-button').click();check(!(await page.locator('dialog[open]').innerText()).includes('DO-NOT-PREVIEW'),'Hidden capability values are excluded');check(await page.evaluate(()=>!window.BAD),'Form preview renders supplied text safely');await page.keyboard.press('Escape');await page.locator('.ux-table-filter input').fill('Beta');check(await page.locator('tbody tr:visible').count()===1,'Page-local table filtering works');
 await page.goto('http://127.0.0.1:8125/purpose.html');check((await page.locator('body').innerText()).includes('My faith in God'),'Personal purpose text is present');if(output)await page.screenshot({path:output+'/personal-purpose.png',fullPage:true});
 const nojs=await browser.newContext({javaScriptEnabled:false});const fallback=await nojs.newPage();await fallback.goto('http://127.0.0.1:8125/promote.html');check(await fallback.locator('[data-promote-step]:visible').count()===5,'No-script form remains complete');await nojs.close();
 check(errors.length===0,'No browser runtime errors: '+errors.join('; '));console.log('PASS: '+checks+' isolated browser checks for Kenya-first contact, suitability, safe review, navigation, workspace and no-script operation. No genuine submission or provider call.');await browser.close();
})().catch(e=>{console.error(e);process.exit(1);});
