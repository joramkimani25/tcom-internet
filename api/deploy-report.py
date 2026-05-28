import paramiko
import os

host = '78.159.111.191'
user = 'root'
pwd = 'bbmyKKGJi2Xk7pZ9'
local = r'C:\Users\j\Desktop\smartOLT\api\generate-report.js'
remote = '/opt/tcom-api/generate-report.js'

print('local exists', os.path.exists(local), local)

client = paramiko.SSHClient()
client.set_missing_host_key_policy(paramiko.AutoAddPolicy())
client.connect(hostname=host, username=user, password=pwd, look_for_keys=False, allow_agent=False)

sftp = client.open_sftp()
remote_dir = os.path.dirname(remote)
try:
    sftp.stat(remote_dir)
except FileNotFoundError:
    print('remote dir missing, creating', remote_dir)
    client.exec_command(f'mkdir -p {remote_dir}')

sftp.put(local, remote)
print('put done')
st = sftp.stat(remote)
print('remote size', st.st_size, 'mtime', st.st_mtime)
sftp.close()
client.close()
