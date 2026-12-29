// Run after next build. Only loopback ports and synthetic records are used.
import http from "node:http";
import { spawn } from "node:child_process";
import assert from "node:assert/strict";
import { once } from "node:events";
import { setTimeout as delay } from "node:timers/promises";
const host = "127.0.0.1";
const items = [true, false].map(fixed => {
    const key = fixed ? "05099" : "05651";
    const amount = fixed ? 151 : null;
    return { equipmentListing:true, slug:"equipment-"+key, title:"Fixture "+key, description:"Test",
        price:{status:fixed?"fixed":"quote",complete:fixed,currency:"GEL",amount},
        items:[{key,model:"Test", name:"Test", quantity:1,unit:"pcs",unitPrice:amount,lineTotal:amount}],
        service:{slug:"security-camera-installation",name:"Test"},availability:"Check stock",inclusions:{installation:false} };
});
import { chromium } from "@playwright/test";
const enabled = !process.argv.includes("--disabled");
const contact = {
    packages_enabled: enabled, phone: "500 000 001", phones: ["500 000 001","500 000 002"],
    phone_labels:[{value:"500 000 001",label:"გაყიდვები",label_en:"Sales",label_ru:"Продажи"},
                  {value:"500 000 002",label:"ტექნიკური",label_en:"Support",label_ru:"Поддержка"}]
};
const catalog = Array.from({length:26}, (_,i) => ({
    ...items[i%2],id:i+1,slug:"equipment-"+(10000+i),title:"Fixture "+(10000+i)
}));
const browser = process.argv.includes("--ssr") ? null : await chromium.launch({executablePath:process.env.CHROMIUM_PATH});
const fixture = http.createServer((req,res)=>{
    res.setHeader("Content-Type","application/json");
    if (req.method !== "GET") res.statusCode = 405;
    res.end(JSON.stringify({data:req.url.startsWith("/api/service-packages?")?catalog:req.url.startsWith("/api/content")?{settings:{contact}}:[]}));
});
fixture.listen(0,host);
await once(fixture,"listening");
const port = 32919;
const base = "http://"+host+":"+port;
const child = spawn(process.execPath,["node_modules/next/dist/bin/next","start","-H",host,"-p",String(port)], {
    env:{...process.env,NEXT_TELEMETRY_DISABLED:"1",BACKEND_API_URL:"http://"+host+":"+fixture.address().port+"/api"},
    stdio:"inherit",
});
try {
    for(let i=0;i<80;i++){
        if(child.exitCode!==null) throw Error("local server failed to start");
        if(await fetch(base+"/robots.txt",{redirect:"manual"}).then(r=>r.ok).catch(()=>false))break;
        await delay(250);
    }
    const page = await browser?.newPage();
    page?.setDefaultTimeout(5000);
    await page?.route("**/*",route=>route.request().url().startsWith(base+"/")?route.continue():route.abort());
    const xml = await (await fetch(base+"/sitemap-main.xml")).text();
    assert.equal(xml.includes("/packages"),enabled,"sitemap");
    for(const prefix of ["","/en","/ru"]){
        const response = await fetch(base+prefix+"/packages");
        assert.equal(response.status, enabled?200:404, prefix+" packages");
        if(!enabled) {
            assert.equal((await fetch(base+prefix+"/packages/equipment-10001")).status,404);
        }
    }
    for(const [prefix,labels] of [["",["გაყიდვები","ტექნიკური"]],["/en",["Sales","Support"]],["/ru",["Продажи","Поддержка"]]]) {
        const html = (await (await fetch(base+prefix+"/contact")).text()).split("<script>")[0];
        for (const label of labels) assert.ok(html.includes(label),prefix+" missing "+label);
        if(!page) continue;
        await page.goto(base+prefix+"/contact");
        for(const label of labels) await page.locator("a[href^='tel:']").filter({hasText:label}).first().waitFor();
        if(!enabled) assert.equal(await page.locator("a[href*='/packages']").count(),0);
    }
    if(enabled){
        const html = (await (await fetch(base+"/packages")).text()).split("<script>")[0];
        assert.equal((html.match(/<article[^>]+id="equipment-/g)||[]).length,12,"initial cards");
        assert.ok(html.includes("კატალოგის გვერდები"));
    }
    if(!page) {
        console.log("PASS SSR enabled =",enabled);
        process.exitCode = 0;
    } else {
    if(enabled){
        await page.goto(base+"/packages");
        const cards = page.locator("#catalog-results article");
        const next = page.getByRole("navigation",{name:"კატალოგის გვერდები"}).getByRole("button",{name:"შემდეგი",exact:true});
        assert.equal(await cards.count(),12);
        await next.click();
        await page.locator("#equipment-10012").waitFor();
        assert.equal(await cards.count(),12);
        await next.click();
        await page.locator("#equipment-10025").waitFor();
        assert.equal(await cards.count(),2);
        assert.equal(await next.isDisabled(),true);
        const search = page.locator('input[type="search"]').first();
        await search.fill("10025");
        await cards.nth(1).waitFor({state:"detached"});
        assert.equal(await cards.count(),1);
        await search.fill("");
        await cards.nth(11).waitFor();
        assert.equal(await cards.count(),12);
    }
    for(const width of [360,1280]) for(const mode of ["light","dark"]) {
        await page.setViewportSize({width,height:800});
        await page.emulateMedia({colorScheme:mode});
        for(const path of enabled?["/","/contact","/packages"]:["/"]){
            await page.goto(base+path);
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),path+" overflow "+width);
        }
    }
    console.log("PASS catalog enabled =",enabled);
    }
} finally {
    child.kill();
    fixture.close();
    await browser?.close();
}
