import mysql.connector

try:
    conn = mysql.connector.connect(
        host="localhost",
        user="ilitmysport_admin",
        password=os.getenv("DB_PASS", ""),
        database="ilitmysport_sportdb"
    )
    cursor = conn.cursor(dictionary=True)
    
    print("--- USERS TABLE (Roles) ---")
    query = """
    SELECT u.id, u.username, u.role AS user_role, s.role AS staff_role, s.department, up.full_name 
    FROM users u 
    LEFT JOIN staff s ON s.user_id = u.id 
    LEFT JOIN user_profiles up ON up.user_id = u.id 
    WHERE u.role IN ('Specialist', 'Department Head', 'DepartmentHead', 'Admin', 'IT Support', 'Centre Head', 'Director') 
       OR s.role IS NOT NULL
    ORDER BY u.id ASC
    """
    cursor.execute(query)
    for row in cursor.fetchall():
        print(f"ID: {row['id']} | Username: {row['username']} | Name: {row['full_name']} | User Role: {row['user_role']} | Staff Role: {row['staff_role']} | Dept: {row['department']}")
        
except Exception as e:
    print("Error:", e)
finally:
    if 'conn' in locals() and conn.is_connected():
        cursor.close()
        conn.close()
