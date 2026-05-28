import re

tables = ['customers','services','invoices','invoice_details','payments','plans','mpesa','mpesa_transactions','routers','radcheck','radusergroup']
with open(r'c:\Users\j\Desktop\smartOLT\tonycomm (6).sql', 'r', encoding='utf-8', errors='ignore') as f:
    buf = ''
    capture = False
    tname = ''
    for line in f:
        m = re.match(r'CREATE TABLE `(\w+)`', line)
        if m:
            tname = m.group(1)
            if tname in tables:
                capture = True
                buf = line
            else:
                capture = False
        elif capture:
            buf += line
            if line.strip().startswith(')'):
                print('=== ' + tname + ' ===')
                print(buf)
                capture = False
                buf = ''
