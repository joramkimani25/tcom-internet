#!/usr/bin/env python3
import json, urllib.request

url = "https://tonycomm.smartolt.com/api/onu/get_all_onus_details"
req = urllib.request.Request(url, headers={
    "X-Token": "94e5a2ebf1c6420fb9fdcd18f1a44619",
    "Accept": "application/json",
})
with urllib.request.urlopen(req, timeout=60) as resp:
    d = json.loads(resp.read())

print("Top keys:", list(d.keys()))
print("status:", d.get("status"))
print("response_code:", d.get("response_code"))

onus = d.get("onus", [])
print(f"\nonus type: {type(onus).__name__}")
print(f"onus count: {len(onus)}")

if onus and isinstance(onus, list):
    first = onus[0]
    print(f"\nFirst ONU type: {type(first).__name__}")
    print(f"First ONU keys: {list(first.keys())}")
    print(f"\nFirst ONU sample:\n{json.dumps(first, indent=2)[:2000]}")
    if len(onus) > 1:
        print(f"\n--- Second ONU ---")
        print(f"username: {onus[1].get('username', 'N/A')}")
        print(f"unique_external_id: {onus[1].get('unique_external_id', 'N/A')}")
elif onus and isinstance(onus, dict):
    items = [(k, v) for k, v in onus.items() if isinstance(v, dict)]
    print(f"Dict with {len(items)} ONU entries")
    if items:
        print(f"First key: {items[0][0]}")
        print(json.dumps(items[0][1], indent=2)[:2000])
