import mysql.connector

for port in [3306, 3307, 3308, 3309]:
    try:
        print(f"Trying port {port}...")
        conn = mysql.connector.connect(
            host='localhost',
            port=port,
            user='ilitmysport_admin',
            password=os.getenv('DB_PASS', ''),
            database='ilitmysport_sportdb'
        )
        cursor = conn.cursor(dictionary=True)
        print("Connected on port", port)
        
        # Inspect users
        cursor.execute("SELECT id, username, role, full_name FROM users WHERE username LIKE '%bennz%' OR username LIKE '%chanthani%'")
        users = cursor.fetchall()
        print("=== Users ===")
        for u in users:
            print(u)
            
        if users:
            uids = ",".join(str(u['id']) for u in users)
            cursor.execute(f"SELECT * FROM consultant_leave_applications WHERE user_id IN ({uids})")
            print("\n=== Leaves ===")
            for l in cursor.fetchall():
                print(l)
        conn.close()
        break
    except Exception as e:
        print(f"Failed on port {port}: {e}")
