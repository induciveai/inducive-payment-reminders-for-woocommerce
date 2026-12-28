#!/usr/bin/env python3
"""End-to-end checks against the shop from start-shop.sh, driving the real admin pages.

Usage: run.py <shop work dir> [port] [legacy]
"""
import difflib
import html
import http.cookiejar
import json
import pathlib
import re
import socket
import sys
import urllib.error
import urllib.parse
import urllib.request

out = pathlib.Path(sys.argv[1]) / "out"
PORT = int(sys.argv[2] if len(sys.argv) > 2 else 9481)
BASE = f"http://127.0.0.1:{PORT}"
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
failures = []
passed = 0
legacy = "legacy" in sys.argv[3:]
LIST = "/wp-admin/edit.php?post_type=shop_order" if legacy else "/wp-admin/admin.php?page=wc-orders"


def open_beyond_loopback():
    with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as route:
        route.connect(("192.0.2.1", 9))
        address = route.getsockname()[0]
    with socket.socket() as client:
        client.settimeout(5)
        return client.connect_ex((address, PORT)) == 0


def order_screen(order_id):
    path = f"/wp-admin/post.php?post={order_id}&action=edit" if legacy else f"{LIST}&action=edit&id={order_id}"
    return get(path)[2]


def check(label, ok, detail=""):
    global passed
    print(("PASS " if ok else "FAIL ") + label + ("" if ok else f"  {detail}"))
    if ok:
        passed += 1
    else:
        failures.append(label)


def get(path, data=None, headers={}):
    request = urllib.request.Request(BASE + path, data=urllib.parse.urlencode(data).encode() if data else None, headers=headers)
    try:
        response = opener.open(request, timeout=180)
        return response.status, response.geturl(), response.read().decode()
    except urllib.error.HTTPError as error:
        return error.code, error.geturl(), error.read().decode()


def harness(action, **params):
    return json.loads(get("/?" + urllib.parse.urlencode({"harness": action, **params}))[2])


def mails():
    log = out / "mail.jsonl"
    found = [json.loads(line) for line in log.read_text().splitlines()] if log.exists() else []
    return [m for m in found if "reminder" in m["subject"].lower() or m["subject"].startswith("Changed")]


def clear_mail():
    (out / "mail.jsonl").unlink(missing_ok=True)


def preview(order_id):
    body = get(f"/wp-admin/admin.php?page=inducive-pr-preview&order_id={order_id}")[2]

    def field(pattern):
        found = re.search(pattern, body, re.S)
        return html.unescape(found.group(1)) if found else None

    return {
        "page": body,
        "to": field(r'<th scope="row">To</th><td>(.*?)</td>'),
        "bcc": field(r'<th scope="row">Bcc</th><td>(.*?)</td>'),
        "subject": field(r'<th scope="row">Subject</th><td>(.*?)</td>'),
        "attachments": field(r'<th scope="row">Attachments</th><td>(.*?)</td>'),
        "body": field(r'srcdoc="(.*?)"></iframe>'),
        "can_send": "Send this reminder" in body,
        "form": {
            "_wpnonce": field(r'name="_wpnonce" value="(\w+)"'),
            "action": "inducive_pr_send",
            "order_id": order_id,
            "hash": field(r'name="hash" value="(\w+)"'),
        },
    }


def send(form, headers={}):
    status, url, _ = get("/wp-admin/admin-post.php", form, headers)
    found = re.search(r"inducive_pr_result=(\w+)", url)
    return status, found.group(1) if found else None


def listed_for_preview():
    body = get(LIST)[2]
    return {int(i) for i in re.findall(r"page=inducive-pr-preview(?:&#038;|&amp;)order_id=(\d+)", body)}


def normal(text):
    return text.replace("\r\n", "\n").strip()


check("shop answers on loopback only", not open_beyond_loopback())
get("/wp-admin/")
harness("opt", k="harness_legacy", v="1" if legacy else "")
ids = harness("seed")
info = harness("info")
print("shop:", info)
names = {v: k for k, v in ids.items()}
clear_mail()

check("order storage is the one under test", harness("info")["hpos"] is not legacy)
listed = {names[i] for i in listed_for_preview()}
check("order list offers preview for pending and on hold only", listed == {"pending_bacs", "pending_none", "onhold_bacs", "onhold_bacs2", "onhold_cheque"}, listed)
for name in ("completed_owed", "completed_paid", "processing_paid", "onhold_paid", "cancelled", "refunded", "failed"):
    p = preview(ids[name])
    check(f"preview refused: {name}", "cannot get a payment reminder" in p["page"] and not p["can_send"])

screen = order_screen(ids['onhold_bacs'])
check("order screen has Preview reminder", "Preview reminder" in screen and 'id="inducive-pr"' in screen)
screen = order_screen(ids['processing_paid'])
check("paid order screen has no reminder box", 'id="inducive-pr"' not in screen)

p = preview(ids["onhold_bacs"])
check("preview sends nothing", not mails())
check("preview shows recipient", p["to"] == "onhold_bacs@example.com", p["to"])
check("preview shows subject with order number", f"order {ids['onhold_bacs']}" in (p["subject"] or ""), p["subject"])
check("body has amount, order number, instructions, bank account", all(s in p["body"] for s in ("40.00", str(ids["onhold_bacs"]), "quote your order number", "00000000")))
check("on hold: no pay link", "Pay for this order online" not in p["body"])
check("no invoice claimed", p["attachments"] == "None. No invoice is attached." and "invoice" not in p["body"].lower(), p["attachments"])

status, result = send(p["form"])
sent = mails()
check("Send delivers one email", result == "sent" and len(sent) == 1, (status, result, len(sent)))
if sent:
    check("sent recipient and subject equal the preview", sent[0]["to"] in (p["to"], [p["to"]]) and sent[0]["subject"] == p["subject"], sent[0]["to"])
    check("sent body equals the preview byte for byte", normal(sent[0]["message"]) == normal(p["body"]), list(difflib.unified_diff(normal(p["body"]).splitlines(), normal(sent[0]["message"]).splitlines(), n=0))[:8])
    check("sent without attachments", sent[0]["attachments"] == [])
notes = harness("order", order="onhold_bacs")["notes"]
check("order note records the send", any("Payment reminder sent by hand to onhold_bacs@example.com" in n and "Attachments: none" in n for n in notes), notes)

clear_mail()
status, result = send(p["form"])
check("resubmitting the same form sends nothing", result == "changed" and not mails(), result)
again = preview(ids["onhold_bacs"])
check("new preview counts the earlier send", "so far: 1." in again["page"])
status, result = send(again["form"])
check("a second reminder needs a new preview and click", result == "sent" and len(mails()) == 1, result)
clear_mail()

p = preview(ids["pending_bacs"])
check("pending: pay link present", "Pay for this order online" in p["body"] and "order-pay" in p["body"])
p = preview(ids["pending_none"])
check("pending without method: pay link is the way to pay", p["can_send"] and "order-pay" in p["body"] and "How to pay" not in p["body"])

p = preview(ids["onhold_bacs2"])
harness("pay", order="onhold_bacs2")
status, result = send(p["form"])
check("paid since preview: nothing sent", result == "not_eligible" and not mails(), result)

p = preview(ids["pending_bacs"])
harness("status", order="pending_bacs", to="cancelled")
status, result = send(p["form"])
check("cancelled since preview: nothing sent", result == "not_eligible" and not mails(), result)

p = preview(ids["onhold_cheque"])
status, _ = send({**p["form"], "_wpnonce": "bad0000000"})
check("bad nonce refused", status == 403 and not mails(), status)
status, _ = send(p["form"], {"X-Harness-Nocap": "1"})
check("user without edit_shop_orders refused", status == 403 and not mails(), status)
status = get(f"/wp-admin/admin.php?page=inducive-pr-preview&order_id={ids['onhold_cheque']}", headers={"X-Harness-Nocap": "1"})[0]
check("preview page refused without capability", status == 403, status)
status = get(f"/wp-admin/admin-post.php?action=inducive_pr_send&order_id={ids['onhold_cheque']}")[0]
check("GET cannot send", status == 403 and not mails(), status)

harness("settings", subject="Changed subject {order_number}")
status, result = send(p["form"])
check("email edited since preview: nothing sent", result == "changed" and not mails(), result)
p = preview(ids["onhold_cheque"])
check("subject setting used", p["subject"] == f"Changed subject {ids['onhold_cheque']}", p["subject"])
harness("settings", subject="")

harness("opt", k="harness_attach", v="1")
harness("opt", k="harness_bcc", v="1")
p = preview(ids["onhold_cheque"])
check("another plugin's attachment is listed", p["attachments"] == "invented-invoice.txt", p["attachments"])
check("another plugin's Bcc is shown", p["bcc"] == "books@example.com", p["bcc"])
status, result = send(p["form"])
sent = mails()
check("that attachment is really sent and noted", result == "sent" and sent and sent[0]["attachments"][0].endswith("invented-invoice.txt") and any("invented-invoice.txt" in n for n in harness("order", order="onhold_cheque")["notes"]), result)
harness("opt", k="harness_attach", v="")
harness("opt", k="harness_bcc", v="")
clear_mail()

harness("opt", k="harness_mail_fails", v="1")
p = preview(ids["onhold_cheque"])
status, result = send(p["form"])
notes = harness("order", order="onhold_cheque")["notes"]
check("mail failure is reported and noted", result == "failed" and "could not be sent" in notes[-1], (result, notes[-1]))
harness("opt", k="harness_mail_fails", v="")
clear_mail()

harness("name", order="pending_none", to="Sam &lt;b&gt; &amp; Co")
clear_mail()
p = preview(ids["pending_none"])
status, result = send(p["form"])
sent = mails()
check("entities in a customer name preview exactly as sent", result == "sent" and sent and normal(sent[0]["message"]) == normal(p["body"]), result)
clear_mail()

harness("admin_locale", to="de_DE")
harness("opt", k="harness_locale_probe", v="1")
p = preview(ids["onhold_cheque"])
check("admin in another language: preview is built in the shop's", "locale=en_US" in p["subject"] and "locale=en_US" in p["body"] and "de_DE" not in p["subject"] + p["body"], p["subject"])
status, result = send(p["form"])
sent = mails()
check("admin in another language: the shop's language is what gets sent", result == "sent" and sent and "locale=en_US" in sent[0]["subject"] and normal(sent[0]["message"]) == normal(p["body"]), result)
harness("opt", k="harness_locale_probe", v="")
harness("admin_locale", to="")
clear_mail()

harness("name", order="pending_none", to="")
p = preview(ids["pending_none"])
check("blank first name greets with no gap", "Hi,</p>" in p["body"] or "Hi,\n" in p["body"], re.findall(r"Hi[^\n<]*", p["body"]))

p = preview(ids["onhold_cheque"])
harness("lock", order="onhold_cheque")
status, result = send(p["form"])
check("a send already in progress blocks a second one", result == "busy" and not mails(), result)
harness("unlock", order="onhold_cheque")

harness("cheque_blank")
p = preview(ids["onhold_cheque"])
status, result = send(p["form"])
check("no way to pay: no Send button and a forged post sends nothing", not p["can_send"] and result == "changed" and not mails(), (p["can_send"], result))

order_id = ids["completed_owed"]
screen = order_screen(order_id)
mark = re.search(r'href="([^"]*action=inducive_pr_mark[^"]*)"', screen)
check("completed order offers Mark as unpaid", bool(mark) and "Mark as unpaid" in screen and "Preview reminder" not in screen)
if mark:
    get(html.unescape(mark.group(1)).replace(BASE, ""))
check("marked completed order is listed", order_id in listed_for_preview())
p = preview(order_id)
check("completed unpaid: instructions, no pay link", p["can_send"] and "00000000" in p["body"] and "Pay for this order online" not in p["body"])
harness("status", order="completed_owed", to="processing")
harness("status", order="completed_owed", to="completed")
check("a status change clears the unpaid mark", harness("order", order="completed_owed")["mark"] == "" and order_id not in listed_for_preview())
status, result = send(p["form"])
check("stale preview of an unmarked order sends nothing", result == "not_eligible" and not mails(), result)

harness("charged", order="completed_paid")
screen = order_screen(ids["completed_paid"])
check("an order a gateway charged cannot be marked unpaid", "Mark as unpaid" not in screen and 'id="inducive-pr"' not in screen)

check("no scheduled tasks of ours", harness("info")["cron"] == [])
debug = out / "debug.log"
ours = [l for l in debug.read_text().splitlines() if re.search(r"inducive|admin-header\.php|PHP (Fatal|Warning|Deprecated)", l, re.I)] if debug.exists() else []
check("no PHP notices or warnings from the plugin", not ours, ours[:3])
print(f"\n{passed} passed, {len(failures)} failed")
sys.exit(1 if failures else 0)
