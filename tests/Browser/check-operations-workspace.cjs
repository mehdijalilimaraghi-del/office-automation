const fs = require("fs"),
    path = require("path"),
    cp = require("child_process");
const root = process.argv[2];
if (!root) throw Error("A generated fixture directory is required");
const origin = fs.readFileSync(path.join(root, "origin.txt"), "utf8").trim();
const profile = path.join(root, "chrome-" + Date.now());
fs.mkdirSync(profile);
const child = cp.spawn(
    process.env.SALES_TEST_BROWSER ||
        "C:/Program Files/Google/Chrome/Application/chrome.exe",
    [
        "--headless=new",
        "--disable-gpu",
        "--no-first-run",
        "--remote-debugging-port=0",
        "--user-data-dir=" + profile,
        "about:blank",
    ],
    { windowsHide: true, stdio: "ignore" },
);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
(async () => {
    let socket;
    try {
        const file = path.join(profile, "DevToolsActivePort");
        for (let i = 0; i < 150 && !fs.existsSync(file); i++) await sleep(100);
        if (!fs.existsSync(file))
            throw Error("Isolated Chrome did not expose its debugging port");
        const port = fs.readFileSync(file, "utf8").split(/\r?\n/)[0];
        const target = await (
            await fetch("http://127.0.0.1:" + port + "/json/new?about:blank", {
                method: "PUT",
            })
        ).json();
        socket = new WebSocket(target.webSocketDebuggerUrl);
        await new Promise((ok, no) => {
            socket.onopen = ok;
            socket.onerror = no;
        });
        let id = 0;
        const pending = new Map(),
            errors = [];
        socket.onmessage = (e) => {
            const m = JSON.parse(e.data);
            if (m.id) {
                const p = pending.get(m.id);
                pending.delete(m.id);
                if (m.error) p.reject(Error(m.error.message));
                else p.resolve(m.result);
            } else if (
                m.method === "Network.responseReceived" &&
                m.params.response.status >= 400
            )
                console.error(
                    "HTTP " +
                        m.params.response.status +
                        " " +
                        m.params.response.url,
                );
            else if (m.method === "Network.loadingFailed")
                console.error("NETWORK " + JSON.stringify(m.params));
            else if (
                m.method === "Runtime.consoleAPICalled" &&
                m.params.type === "error"
            )
                (errors.push("Vue console error"),
                    console.error("CONSOLE " + JSON.stringify(m.params.args)));
            else if (m.method === "Runtime.exceptionThrown")
                (console.error(JSON.stringify(m.params.exceptionDetails)),
                    errors.push(
                        m.params.exceptionDetails.text +
                            ": " +
                            (m.params.exceptionDetails.exception?.description ??
                                ""),
                    ));
        };
        const send = (method, params = {}) =>
            new Promise((resolve, reject) => {
                const n = ++id;
                pending.set(n, { resolve, reject });
                socket.send(JSON.stringify({ id: n, method, params }));
            });
        const evaluate = async (expression) => {
            const r = await send("Runtime.evaluate", {
                expression,
                returnByValue: true,
                awaitPromise: true,
            });
            if (r.exceptionDetails) throw Error(r.exceptionDetails.text);
            return r.result.value;
        };
        await send("Page.enable");
        await send("Network.enable");
        await send("Runtime.enable");
        const results = [];
        async function page(url, width, name) {
            await send("Emulation.setDeviceMetricsOverride", {
                width,
                height: 1000,
                deviceScaleFactor: 1,
                mobile: false,
            });
            await send("Page.navigate", { url: origin + url });
            let ready = false;
            for (let i = 0; i < 100; i++) {
                await sleep(100);
                if (
                    await evaluate(
                        'Boolean(document.querySelector("#main-content"))',
                    )
                ) {
                    ready = true;
                    break;
                }
            }
            if (!ready)
                throw Error(
                    "Page did not render " +
                        url +
                        " " +
                        (await evaluate(
                            "document.documentElement.outerHTML.slice(-1200)",
                        )),
                );
            await evaluate("document.fonts.ready.then(()=>true)");
            await sleep(200);
            const metrics = await evaluate(
                '({width:innerWidth,scroll:document.documentElement.scrollWidth,main:document.querySelector("#main-content").getBoundingClientRect().right,sidebar:document.querySelector("aside[aria-label=\\"ناوبری دسکتاپ\\"]").getBoundingClientRect().left})',
            );
            if (metrics.scroll > width)
                throw Error("Overflow " + url + ": " + JSON.stringify(metrics));
            const shot = await send("Page.captureScreenshot", {
                format: "png",
                captureBeyondViewport: false,
            });
            fs.writeFileSync(
                path.join(root, name + ".png"),
                Buffer.from(shot.data, "base64"),
            );
            results.push({ url, ...metrics });
        }

        const pages=[['/operations','overview'],['/operations/requests','requests'],['/operations/requests/create','request-form'],['/operations/requests/1','request-detail'],['/operations/hr/me','own-record'],['/operations/hr/people','people'],['/operations/hr/people/1','managed-record'],['/operations/hr/people/1/leave-ledger','ledger'],['/operations/hr/policies','policies'],['/operations/settings','settings'],['/operations/delegates/hr','delegates'],['/operations/inventory','inventory'],['/operations/inventory/masters','masters'],['/operations/inventory/movements','movements']];
        pages.push(['/operations/hr/people/1/history','employment-history'],['/operations/procurement','procurement'],['/operations/procurement/1','procurement-case'],['/operations/assets','assets'],['/operations/assets/create','asset-form'],['/operations/assets/1','asset-detail'],['/operations/assets/categories','asset-categories'],['/operations/chat','chat-list'],['/operations/chat/1','chat-thread']);
        for(const [url,name] of pages){await page(url,1440,name+'-desktop');await page(url,390,name+'-mobile');}
        await page('/operations/inventory/movements',390,'movement-create-mobile');
        await evaluate(`([...document.querySelectorAll('button')].find(b=>b.innerText.trim()==='سند جدید')).click()`);await sleep(250);
        if(!(await evaluate(`document.body.innerText.includes('ثبت گردش جدید')`)))throw Error('Movement form did not open');
        await page('/operations/hr/me',390,'own-record-tabs');
        await evaluate(`([...document.querySelectorAll('button')].find(b=>b.innerText.trim()==='ماندهٔ مرخصی')).click()`);await sleep(200);
        if(!(await evaluate(`document.body.innerText.includes('گردش کامل مانده')`)))throw Error('Leave panel missing');
        if (errors.length) throw Error(errors.join("\n"));
        console.log(
            JSON.stringify({
                results,
                errors,
                movementForm:true,
                employeeTabs:true,
            }),
        );
        await send("Browser.close");
        socket.close();
    } catch (e) {
        console.error(e.message);
        process.exitCode = 1;
        socket?.close();
        child.kill();
    }
})();
