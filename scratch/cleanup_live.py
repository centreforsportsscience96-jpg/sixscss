import ftplib, io, os

os.makedirs('scratch/server_incident_backup', exist_ok=True)

ftp = ftplib.FTP()
ftp.connect('ilitmysport.com', 21, timeout=10)
ftp.login('ilitmysport', 'Ilit@223344')
ftp.cwd('/public_html')

# 1. Backup malicious files for incident records
for target in ['.htaccess', 'compact.html', 'mg-ftx.zip', '0777e9b0571005524ef1999110ad3c96.txt']:
    try:
        buf = io.BytesIO()
        ftp.retrbinary(f'RETR {target}', buf.write)
        with open(f'scratch/server_incident_backup/{target}', 'wb') as f:
            f.write(buf.getvalue())
        print(f'Backed up {target}')
    except Exception as e:
        print(f'Could not backup {target}: {e}')

# 2. Restore clean .htaccess
clean_htaccess = """# Buffer all PHP output from the very start of each request so that a stray
# BOM or whitespace before a <?php tag can never break header()/session
# calls with "headers already sent" warnings.
<IfModule mod_php.c>
    php_value output_buffering On
</IfModule>
<IfModule mod_php7.c>
    php_value output_buffering On
</IfModule>
<IfModule mod_php8.c>
    php_value output_buffering On
</IfModule>
DirectoryIndex index.html index.php
"""

ftp.storbinary('STOR .htaccess', io.BytesIO(clean_htaccess.encode('utf-8')))
print('Clean .htaccess uploaded successfully.')

# 3. Delete compact.html, mg-ftx.zip, 0777e9b0571005524ef1999110ad3c96.txt
for target in ['compact.html', 'mg-ftx.zip', '0777e9b0571005524ef1999110ad3c96.txt']:
    try:
        ftp.delete(target)
        print(f'Deleted malicious file: {target}')
    except Exception as e:
        print(f'Could not delete {target}: {e}')

# 4. Remove /public_html/ftx and its files
try:
    ftp.cwd('/public_html/ftx')
    for f in ftp.nlst():
        if f not in ['.', '..']:
            try:
                ftp.delete(f)
                print(f'Deleted ftx/{f}')
            except:
                pass
    ftp.cwd('/public_html')
    ftp.rmd('ftx')
    print('Deleted malicious directory: /public_html/ftx')
except Exception as e:
    print('Could not clean ftx directory:', e)

ftp.quit()
print('Cleanup completed.')
