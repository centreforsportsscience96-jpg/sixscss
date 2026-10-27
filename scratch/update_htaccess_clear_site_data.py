import ftplib, io

ftp = ftplib.FTP()
ftp.connect('ilitmysport.com', 21, timeout=10)
ftp.login('ilitmysport', 'Ilit@223344')
ftp.cwd('/public_html')

clean_htaccess = """# Buffer all PHP output from the very start of each request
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
    Header always set Clear-Site-Data "\\"cache\\", \\"storage\\""
    Header always set Cache-Control "no-store, no-cache, must-revalidate, max-age=0"
    Header always set Pragma "no-cache"
    Header always set Expires "0"
</IfModule>

DirectoryIndex index.html index.php
"""

ftp.storbinary('STOR .htaccess', io.BytesIO(clean_htaccess.encode('utf-8')))
print('Updated .htaccess with Clear-Site-Data header.')
ftp.quit()
