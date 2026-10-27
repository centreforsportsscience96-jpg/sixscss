import ftplib, io

ftp = ftplib.FTP()
ftp.connect('ilitmysport.com', 21, timeout=10)
ftp.login('ilitmysport', 'Ilit@223344')
ftp.cwd('/public_html')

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

<IfModule mod_headers.c>
    Header set Cache-Control "no-cache, no-store, must-revalidate"
    Header set Pragma "no-cache"
    Header set Expires 0
</IfModule>

DirectoryIndex index.html index.php
"""

ftp.storbinary('STOR .htaccess', io.BytesIO(clean_htaccess.encode('utf-8')))
print('Updated .htaccess with no-cache headers successfully.')
ftp.quit()
