import os
import ssl
from ftplib import FTP, FTP_TLS

files_to_upload = [
    "ajax_staff_bank_details.php",
    "includes/bank_details_modal.php",
    "it_salary_management.php",
    "it_staff_attendance.php",
    "export_it_salary.php",
    "super_admin_staff_attendance.php",
    "export_super_admin_staff_attendance.php",
    "test_query.php"
]

host = "ilitmysport.com"
user = "ilitmysport"
password = "Ilit@223344"
remote_base = "/public_html/"

def upload_ftps():
    print("Trying FTP_TLS (Explicit TLS)...")
    try:
        ftps = FTP_TLS()
        ftps.connect(host, 21, timeout=10)
        ftps.login(user, password)
        ftps.prot_p()
        
        for local_file in files_to_upload:
            remote_path = remote_base + local_file.replace("\\", "/")
            print(f"Uploading {local_file} to {remote_path}...")
            
            # Ensure remote directory exists (e.g. for includes/)
            dir_parts = local_file.split("/")
            if len(dir_parts) > 1:
                remote_dir = remote_base + "/".join(dir_parts[:-1])
                try:
                    ftps.cwd(remote_dir)
                except Exception:
                    # Create directory if it doesn't exist
                    ftps.mkd(remote_dir)
            
            # Upload file
            with open(local_file, "rb") as f:
                ftps.storbinary(f"STOR {remote_path}", f)
        ftps.quit()
        print("Upload successful!")
        return True
    except Exception as e:
        print(f"FTP_TLS failed: {e}")
        return False

def upload_ftp():
    print("Trying standard FTP (unencrypted)...")
    try:
        ftp = FTP()
        ftp.connect(host, 21, timeout=10)
        ftp.login(user, password)
        
        for local_file in files_to_upload:
            remote_path = remote_base + local_file.replace("\\", "/")
            print(f"Uploading {local_file} to {remote_path}...")
            
            # Ensure remote directory exists
            dir_parts = local_file.split("/")
            if len(dir_parts) > 1:
                remote_dir = remote_base + "/".join(dir_parts[:-1])
                try:
                    ftp.cwd(remote_dir)
                except Exception:
                    ftp.mkd(remote_dir)
            
            with open(local_file, "rb") as f:
                ftp.storbinary(f"STOR {remote_path}", f)
        ftp.quit()
        print("Upload successful!")
        return True
    except Exception as e:
        print(f"Standard FTP failed: {e}")
        return False

if __name__ == "__main__":
    if not upload_ftps():
        upload_ftp()
