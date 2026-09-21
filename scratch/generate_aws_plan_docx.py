import os
import docx
from docx import Document
from docx.shared import Inches, Pt, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_ALIGN_VERTICAL
from docx.oxml import OxmlElement, parse_xml
from docx.oxml.ns import nsdecls, qn

def create_element(name):
    return OxmlElement(name)

def set_cell_background(cell, fill_color):
    tcPr = cell._element.get_or_add_tcPr()
    shd = parse_xml(f'<w:shd {nsdecls("w")} w:fill="{fill_color}"/>')
    tcPr.append(shd)

def set_cell_margins(cell, top=100, bottom=100, left=150, right=150):
    tcPr = cell._element.get_or_add_tcPr()
    tcMar = parse_xml(f'<w:tcMar {nsdecls("w")}><w:top w:w="{top}" w:type="dxa"/><w:bottom w:w="{bottom}" w:type="dxa"/><w:left w:w="{left}" w:type="dxa"/><w:right w:w="{right}" w:type="dxa"/></w:tcMar>')
    tcPr.append(tcMar)

def set_table_borders(table, color="D3D3D3"):
    tblPr = table._element.xpath('w:tblPr')
    if tblPr:
        borders = parse_xml(f'''
            <w:tblBorders {nsdecls("w")}>
                <w:top w:val="single" w:sz="4" w:space="0" w:color="{color}"/>
                <w:bottom w:val="single" w:sz="4" w:space="0" w:color="{color}"/>
                <w:insideH w:val="single" w:sz="4" w:space="0" w:color="{color}"/>
                <w:insideV w:val="none"/>
                <w:left w:val="none"/>
                <w:right w:val="none"/>
            </w:tblBorders>
        ''')
        tblPr[0].append(borders)

def add_callout(doc, text, title="IMPORTANT"):
    tbl = doc.add_table(rows=1, cols=1)
    tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    cell = tbl.cell(0, 0)
    set_cell_background(cell, "F0F4F8")
    set_cell_margins(cell, top=140, bottom=140, left=200, right=200)
    
    tcPr = cell._element.get_or_add_tcPr()
    borders = parse_xml(f'''
        <w:tcBorders {nsdecls("w")}>
            <w:top w:val="none"/>
            <w:left w:val="single" w:sz="24" w:space="0" w:color="0284C7"/>
            <w:bottom w:val="none"/>
            <w:right w:val="none"/>
        </w:tcBorders>
    ''')
    tcPr.append(borders)
    
    p = cell.paragraphs[0]
    p.paragraph_format.space_before = Pt(2)
    p.paragraph_format.space_after = Pt(2)
    run_t = p.add_run(f"📌 {title}: ")
    run_t.bold = True
    run_t.font.name = "Calibri"
    run_t.font.size = Pt(10.5)
    run_t.font.color.rgb = RGBColor(2, 132, 199)
    
    run = p.add_run(text)
    run.font.name = "Calibri"
    run.font.size = Pt(10.5)
    run.font.color.rgb = RGBColor(30, 41, 59)
    
    doc.add_paragraph() # spacing

def generate_doc(output_path):
    doc = Document()
    
    # Page Margins
    sections = doc.sections
    for section in sections:
        section.top_margin = Inches(1)
        section.bottom_margin = Inches(1)
        section.left_margin = Inches(1)
        section.right_margin = Inches(1)

    # Styles & Colors
    PRIMARY_COLOR = RGBColor(11, 37, 69)     # Deep Navy #0B2545
    SECONDARY_COLOR = RGBColor(2, 132, 199)  # Accent Blue #0284C7
    TEXT_DARK = RGBColor(30, 41, 59)         # Dark Slate #1E293B
    
    # Title Page / Header Title
    title_p = doc.add_paragraph()
    title_p.paragraph_format.space_before = Pt(0)
    title_p.paragraph_format.space_after = Pt(6)
    title_run = title_p.add_run("AWS CLOUD MIGRATION PLAN & ARCHITECTURE SPECIFICATION")
    title_run.font.name = "Calibri"
    title_run.font.size = Pt(24)
    title_run.font.bold = True
    title_run.font.color.rgb = PRIMARY_COLOR
    
    subtitle_p = doc.add_paragraph()
    subtitle_p.paragraph_format.space_after = Pt(20)
    sub_run = subtitle_p.add_run("Target Application: ILitMySport (Sports Science & Athlete Management Platform)")
    sub_run.font.name = "Calibri"
    sub_run.font.size = Pt(14)
    sub_run.font.color.rgb = SECONDARY_COLOR
    sub_run.font.italic = True

    # Metadata Table
    meta_tbl = doc.add_table(rows=4, cols=2)
    meta_tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    meta_data = [
        ("Document Type:", "Cloud Architecture & Infrastructure Migration Roadmap"),
        ("Prepared For:", "ILitMySport Engineering & Leadership Team"),
        ("Target Platform:", "Amazon Web Services (AWS) - High Availability & Auto-Scaling"),
        ("Date & Version:", "September 2026 | Version 1.0 (Final)")
    ]
    for i, (k, v) in enumerate(meta_data):
        c0 = meta_tbl.cell(i, 0)
        c1 = meta_tbl.cell(i, 1)
        set_cell_background(c0, "F8FAFC")
        set_cell_background(c1, "FFFFFF")
        set_cell_margins(c0, top=60, bottom=60, left=100, right=100)
        set_cell_margins(c1, top=60, bottom=60, left=100, right=100)
        
        p0 = c0.paragraphs[0]
        p0.paragraph_format.space_after = Pt(2)
        r0 = p0.add_run(k)
        r0.bold = True
        r0.font.size = Pt(10)
        r0.font.color.rgb = PRIMARY_COLOR
        
        p1 = c1.paragraphs[0]
        p1.paragraph_format.space_after = Pt(2)
        r1 = p1.add_run(v)
        r1.font.size = Pt(10)
        r1.font.color.rgb = TEXT_DARK
        
    set_table_borders(meta_tbl, "CBD5E1")
    doc.add_paragraph()

    def add_h1(text):
        p = doc.add_paragraph()
        p.paragraph_format.space_before = Pt(18)
        p.paragraph_format.space_after = Pt(6)
        p.paragraph_format.keep_with_next = True
        run = p.add_run(text)
        run.font.name = "Calibri"
        run.font.size = Pt(16)
        run.font.bold = True
        run.font.color.rgb = PRIMARY_COLOR
        return p

    def add_h2(text):
        p = doc.add_paragraph()
        p.paragraph_format.space_before = Pt(12)
        p.paragraph_format.space_after = Pt(4)
        p.paragraph_format.keep_with_next = True
        run = p.add_run(text)
        run.font.name = "Calibri"
        run.font.size = Pt(13)
        run.font.bold = True
        run.font.color.rgb = SECONDARY_COLOR
        return p

    def add_p(text):
        p = doc.add_paragraph()
        p.paragraph_format.space_after = Pt(6)
        p.paragraph_format.line_spacing = 1.15
        run = p.add_run(text)
        run.font.name = "Calibri"
        run.font.size = Pt(11)
        run.font.color.rgb = TEXT_DARK
        return p

    def add_bullet(bold_prefix, text):
        p = doc.add_paragraph(style='List Bullet')
        p.paragraph_format.space_after = Pt(4)
        p.paragraph_format.line_spacing = 1.15
        r_pre = p.add_run(bold_prefix)
        r_pre.bold = True
        r_pre.font.name = "Calibri"
        r_pre.font.size = Pt(10.5)
        r_pre.font.color.rgb = PRIMARY_COLOR
        
        r_txt = p.add_run(text)
        r_txt.font.name = "Calibri"
        r_txt.font.size = Pt(10.5)
        r_txt.font.color.rgb = TEXT_DARK
        return p

    # 1. Executive Summary
    add_h1("1. Executive Summary")
    add_p("The ILitMySport application is a comprehensive sports science, athlete management, clinical physio, biomechanics evaluation, and departmental ERP suite. Currently hosted on a monolithic single-server setup, the platform faces challenges in scalability, session persistence, distributed file storage, security compliance, and high availability.")
    add_p("This document outlines the end-to-end cloud migration strategy to transition ILitMySport to Amazon Web Services (AWS). The proposed architecture replaces stateful single-server dependencies with cloud-native, highly available, auto-scaling, and secure AWS infrastructure.")
    add_p("Key Objectives of the AWS Migration:")
    add_bullet("Zero/Minimal Downtime Cutover: ", "Execute database and file synchronization with minimal disruption to ongoing operations.")
    add_bullet("High Availability & Fault Tolerance: ", "Multi-Availability Zone (Multi-AZ) architecture for compute, database, and caching layers with 99.99% uptime SLA.")
    add_bullet("Elastic Scalability: ", "Auto-scaling web nodes capable of absorbing traffic spikes during peak testing sessions and athlete assessments.")
    add_bullet("Stateless Application Decoupling: ", "Offloading session management to Amazon ElastiCache (Redis) and file storage to Amazon S3 + CloudFront CDN.")
    add_bullet("Enterprise Security & Compliance: ", "VPC isolation, AWS WAF, encryption at rest and in transit, and centralized secrets management.")

    # 2. Current Architecture & Codebase Assessment
    add_h1("2. Codebase Audit & Architectural Assessment")
    add_p("A rigorous code audit of the ILitMySport codebase was performed to identify legacy technical debt, dependencies, and tight couplings that must be modernized during the cloud transition.")
    
    add_h2("Technical Profile Summary")
    audit_tbl = doc.add_table(rows=7, cols=3)
    audit_tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    headers = ["Component", "Current Implementation", "AWS Migration Target & Action"]
    hdr_cells = audit_tbl.rows[0].cells
    for j, h in enumerate(headers):
        set_cell_background(hdr_cells[j], "0B2545")
        p = hdr_cells[j].paragraphs[0]
        r = p.add_run(h)
        r.bold = True
        r.font.color.rgb = RGBColor(255, 255, 255)
        r.font.size = Pt(10)
        set_cell_margins(hdr_cells[j], top=80, bottom=80, left=100, right=100)

    rows_data = [
        ("Web / App Layer", "Monolithic PHP (v7.4/8.x) on Apache/Nginx web server", "AWS ECS Fargate (Containerized PHP-FPM + Nginx) behind ALB"),
        ("Database", "MySQL / MariaDB (ilitmysport_sportdb) with JSON columns & FKs", "Amazon RDS for MySQL (Multi-AZ Instance with Read Replicas)"),
        ("Session Storage", "Local file-based sessions (.sessions/ directory on disk)", "Amazon ElastiCache for Redis (Centralized, persistent session cache)"),
        ("File Uploads / Assets", "Local disk storage (uploads/, documents/, biomech/)", "Amazon S3 Bucket + Amazon CloudFront CDN (Private, encrypted)"),
        ("Scheduled Jobs", "Local server crontab (cron_attendance_check.php, notifications)", "Amazon EventBridge Rules triggering AWS Lambda / ECS Scheduled Tasks"),
        ("Email Infrastructure", "Direct cPanel SMTP (mail.ilitmysport.com) via PHPMailer", "Amazon SES (Simple Email Service) with DKIM/SPF & SNS topic alerts")
    ]
    
    for i, row in enumerate(rows_data, start=1):
        r_cells = audit_tbl.rows[i].cells
        bg = "F8FAFC" if i % 2 == 1 else "FFFFFF"
        for j, val in enumerate(row):
            set_cell_background(r_cells[j], bg)
            set_cell_margins(r_cells[j], top=60, bottom=60, left=100, right=100)
            p = r_cells[j].paragraphs[0]
            r = p.add_run(val)
            r.font.size = Pt(9.5)
            r.font.color.rgb = TEXT_DARK
            if j == 0:
                r.bold = True
                
    set_table_borders(audit_tbl, "CBD5E1")
    doc.add_paragraph()

    add_h2("Critical Code Findings & Refactoring Prerequisites")
    add_bullet("Hardcoded Database Credentials: ", "Database connections (host 'localhost', user 'ilitmysport_admin', password, DB name) are hardcoded across 40+ PHP files (e.g. export_it_staff_attendance.php, get_athlete_info.php). Connection logic must be refactored into a single db.php module reading environment variables from AWS Secrets Manager / Parameter Store.")
    add_bullet("Stateful Local File Storage: ", "Files uploaded via move_uploaded_file() (profile photos, medical certificates, biomechanics PDFs, intern records) are saved directly to local disk. These must be refactored to stream directly to Amazon S3 using AWS SDK for PHP.")
    add_bullet("Local Disk Session Storage: ", "session_init.php writes session files locally into .sessions/. In a multi-node load-balanced environment, this causes session loss. Session storage handler will be switched to Redis.")

    add_callout(doc, "All hardcoded credentials checked into PHP files present a major security vulnerability. As part of Phase 1, credentials will be purged from source control and placed securely into AWS Secrets Manager.", "SECURITY ALERT")

    # 3. Target AWS Architecture Design
    add_h1("3. Proposed Target AWS Architecture")
    add_p("The target AWS architecture is engineered for multi-tier isolation, zero single points of failure, automated scaling, and enterprise-grade security.")

    add_h2("High-Level AWS Architectural Diagram (Logical Flow)")
    arch_flow = (
        "[ Users / Mobile / Web Clients ]\n"
        "             │\n"
        "             ▼\n"
        "[ AWS WAF (Web Application Firewall) & Route 53 DNS ]\n"
        "             │\n"
        "             ▼\n"
        "[ Amazon CloudFront CDN ] ─── (Static Assets & Public Media) ───► [ Amazon S3 Private Bucket ]\n"
        "             │\n"
        "             ▼\n"
        "[ Application Load Balancer (ALB) ] (SSL Termination via ACM)\n"
        "             │\n"
        "    ┌────────┴────────┐  (VPC Private Subnets - Multi-AZ)\n"
        "    ▼                 ▼\n"
        "[ ECS Task (AZ-1) ]  [ ECS Task (AZ-2) ]  ◄── (Auto Scaling Fargate Tasks: Nginx + PHP-FPM)\n"
        "    │                 │\n"
        "    ├─────────────────┼──────────────────┐\n"
        "    ▼                 ▼                  ▼\n"
        "[ Amazon RDS MySQL ]  [ Amazon ElastiCache ]  [ AWS Secrets Manager / SES / S3 ]\n"
        " (Multi-AZ Standby)    (Redis Session Cache)"
    )
    
    flow_tbl = doc.add_table(rows=1, cols=1)
    flow_tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    c = flow_tbl.cell(0, 0)
    set_cell_background(c, "0F172A")
    set_cell_margins(c, top=140, bottom=140, left=180, right=180)
    p_flow = c.paragraphs[0]
    r_flow = p_flow.add_run(arch_flow)
    r_flow.font.name = "Consolas"
    r_flow.font.size = Pt(9.5)
    r_flow.font.color.rgb = RGBColor(56, 189, 248) # Cyan terminal look
    doc.add_paragraph()

    add_h2("Detailed Architecture Breakdown by Tier")
    
    add_bullet("1. Networking & VPC Infrastructure: ", "A dedicated Amazon VPC (10.0.0.0/16) spanning 2 Availability Zones. Public subnets host ALB and NAT Gateways. Private Application subnets host ECS Fargate containers. Private Isolated Data subnets host RDS MySQL and ElastiCache Redis clusters.")
    add_bullet("2. Compute Tier (AWS ECS Fargate): ", "Containerized micro-services using Docker (Nginx 1.25 + PHP-FPM 8.2). ECS Fargate manages task lifecycle automatically without underlying EC2 server maintenance. Target Tracking Auto Scaling dynamically adds/removes tasks based on CPU (>70%) and active connection metrics.")
    add_bullet("3. Database Tier (Amazon RDS for MySQL): ", "Engine: MySQL 8.0 Multi-AZ deployment. Primary master node in Subnet AZ-1 with synchronous replication to Standby node in Subnet AZ-2. Automated daily snapshots, point-in-time recovery (PITR) up to 35 days, and storage auto-scaling up to 1 TB.")
    add_bullet("4. Caching & Session Tier (Amazon ElastiCache Redis): ", "Managed Redis cluster running in Private Data Subnets. Provides sub-millisecond session state lookup for PHP sessions and frequent dictionary database queries (e.g. Parameters_Dictionary, site settings).")
    add_bullet("5. Object Storage & CDN Tier (Amazon S3 + CloudFront): ", "S3 bucket ilitmysport-media-prod configured with SSE-S3 AES-256 encryption and versioning. CloudFront CDN distributes cached assets globally with low latency. Origin Access Control (OAC) prevents direct public internet access to the S3 bucket.")
    add_bullet("6. Email & Communications (Amazon SES): ", "Amazon Simple Email Service handles transactional emails (registration confirmations, passwords, invoices, reports). Replaces legacy cPanel SMTP with high sender reputation and bounce notifications.")

    # 4. Detailed Component Specification
    add_h1("4. AWS Services & Component Specifications")
    
    spec_tbl = doc.add_table(rows=9, cols=3)
    spec_tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    s_headers = ["AWS Service", "Configuration Specification", "Role & Purpose"]
    for j, h in enumerate(s_headers):
        set_cell_background(spec_tbl.rows[0].cells[j], "0B2545")
        p = spec_tbl.rows[0].cells[j].paragraphs[0]
        r = p.add_run(h)
        r.bold = True
        r.font.color.rgb = RGBColor(255, 255, 255)
        r.font.size = Pt(10)
        set_cell_margins(spec_tbl.rows[0].cells[j], top=80, bottom=80, left=100, right=100)

    specs = [
        ("AWS VPC", "10.0.0.0/16 | 2 AZs | 2 Public, 2 Private App, 2 Isolated DB Subnets", "Network perimeter isolation and subnet routing"),
        ("AWS ALB", "Application Load Balancer with HTTP->HTTPS redirect & SSL via ACM", "Traffic distribution and SSL/TLS termination"),
        ("AWS ECS Fargate", "2 vCPU / 4 GB RAM per task | Min Tasks: 2, Max Tasks: 10", "Container execution for Nginx + PHP-FPM web runtime"),
        ("Amazon RDS MySQL", "db.m6g.large (Multi-AZ) | 100 GB gp3 SSD (Autoscaling to 1TB)", "Relational database hosting ilitmysport_sportdb"),
        ("Amazon ElastiCache", "cache.m6g.large Redis Cluster | Multi-AZ with Automatic Failover", "Session persistence and high-speed dynamic data cache"),
        ("Amazon S3", "Private Bucket | Versioning Enabled | Lifecycle Rule to Glacier after 1 yr", "Durable storage for medical docs, biomech reports, avatars"),
        ("Amazon CloudFront", "Price Class 200 | Origin Access Control (OAC) | Custom SSL Domain", "Fast static content delivery & S3 asset streaming"),
        ("AWS Secrets Manager", "KMS Encrypted Secret Keys for DB credentials & Mailer keys", "Secure environment variable injection into ECS tasks")
    ]
    
    for i, row in enumerate(specs, start=1):
        r_cells = spec_tbl.rows[i].cells
        bg = "F8FAFC" if i % 2 == 1 else "FFFFFF"
        for j, val in enumerate(row):
            set_cell_background(r_cells[j], bg)
            set_cell_margins(r_cells[j], top=60, bottom=60, left=100, right=100)
            p = r_cells[j].paragraphs[0]
            r = p.add_run(val)
            r.font.size = Pt(9.5)
            r.font.color.rgb = TEXT_DARK
            if j == 0:
                r.bold = True

    set_table_borders(spec_tbl, "CBD5E1")
    doc.add_paragraph()

    # 5. Application Modernization Plan
    add_h1("5. Application Modernization & Code Refactoring")
    add_p("To prepare the codebase for seamless cloud execution, the following code refactoring steps will be executed in Phase 1:")

    add_h2("1. Centralized Database Connection Factory")
    add_p("A unified config/db.php singleton module will replace all inline mysqli_connect() and new mysqli() calls:")
    
    code_snippet = (
        "<?php\n"
        "// config/db.php - Centralized Database Connection Factory\n"
        "class Database {\n"
        "    private static $instance = null;\n"
        "    public static function getConnection() {\n"
        "        if (self::$instance === null) {\n"
        "            $host = getenv('DB_HOST') ?: '127.0.0.1';\n"
        "            $user = getenv('DB_USER') ?: 'ilitmysport_admin';\n"
        "            $pass = getenv('DB_PASS') ?: '';\n"
        "            $name = getenv('DB_NAME') ?: 'ilitmysport_sportdb';\n"
        "            $port = getenv('DB_PORT') ?: 3306;\n"
        "            self::$instance = new mysqli($host, $user, $pass, $name, $port);\n"
        "            if (self::$instance->connect_error) {\n"
        "                throw new Exception('DB Connection Error: ' . self::$instance->connect_error);\n"
        "            }\n"
        "            self::$instance->set_charset('utf8mb4');\n"
        "        }\n"
        "        return self::$instance;\n"
        "    }\n"
        "}"
    )
    c_tbl = doc.add_table(rows=1, cols=1)
    c_tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    cell_c = c_tbl.cell(0, 0)
    set_cell_background(cell_c, "F1F5F9")
    set_cell_margins(cell_c, top=100, bottom=100, left=140, right=140)
    p_code = cell_c.paragraphs[0]
    r_code = p_code.add_run(code_snippet)
    r_code.font.name = "Consolas"
    r_code.font.size = Pt(9)
    r_code.font.color.rgb = TEXT_DARK
    doc.add_paragraph()

    add_h2("2. Amazon S3 Upload Adapter")
    add_p("All file upload entrypoints (save_my_profile.php, submit_data.php, save_leave_application.php, biomech_upload.php) will be updated to use an S3 Storage Helper utilizing the AWS SDK for PHP v3:")
    add_bullet("Legacy logic: ", "move_uploaded_file($tmp, 'uploads/' . $filename);")
    add_bullet("Modernized logic: ", "S3Storage::uploadFile($tmp, 'uploads/' . $filename, $mimeType);")

    add_h2("3. Redis Session Handler Integration")
    add_p("Update includes/session_init.php to utilize Redis session handler when running in AWS environment:")
    add_bullet("Configuration: ", "ini_set('session.save_handler', 'redis'); ini_set('session.save_path', getenv('REDIS_ENDPOINT'));")

    # 6. Database & Media Migration Strategy
    add_h1("6. Database & Media Data Migration Strategy")
    add_p("Migrating live database records and historical uploaded media files requires strict validation to guarantee zero data loss.")

    add_h2("A. Database Migration (MySQL to Amazon RDS)")
    add_bullet("Initial Baseline Dump: ", "Export existing database using mysqldump with options --single-transaction --quick --routines --triggers --events.")
    add_bullet("Schema Validation: ", "Import baseline dump into Amazon RDS MySQL. Verify foreign key constraints, JSON columns, table indexes, and charset/collation settings (utf8mb4).")
    add_bullet("Delta Sync during Cutover: ", "During cutover maintenance window, set old DB to read-only, execute final delta mysqldump (or configure AWS Database Migration Service - DMS for real-time CDC replication), and verify row counts across all tables.")

    add_h2("B. Media & Uploaded Asset Migration (Local Disk to Amazon S3)")
    add_bullet("Initial Bulk Transfer: ", "Execute AWS CLI s3 sync script to upload all historical files to S3:")
    add_p("   aws s3 sync /var/www/html/uploads s3://ilitmysport-media-prod/uploads --exact-timestamps")
    add_bullet("Permissions & Encryption: ", "Apply default S3 bucket policy enforcing AES-256 SSE encryption and denying public HTTP access.")

    # 7. Step-by-Step Implementation Roadmap
    add_h1("7. Implementation Roadmap & Cutover Plan")
    add_p("The migration will be executed across 5 structured phases over a 3-week timeline:")

    road_tbl = doc.add_table(rows=6, cols=4)
    road_tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    r_headers = ["Phase", "Duration", "Key Deliverables & Tasks", "Sign-off Criteria"]
    for j, h in enumerate(r_headers):
        set_cell_background(road_tbl.rows[0].cells[j], "0B2545")
        p = road_tbl.rows[0].cells[j].paragraphs[0]
        r = p.add_run(h)
        r.bold = True
        r.font.color.rgb = RGBColor(255, 255, 255)
        r.font.size = Pt(10)
        set_cell_margins(road_tbl.rows[0].cells[j], top=80, bottom=80, left=100, right=100)

    roadmap = [
        ("Phase 1: Refactoring", "Days 1 - 4", "Code refactoring (db.php, S3 helper, Redis session), Docker container creation", "All unit tests & local Docker build passing cleanly"),
        ("Phase 2: AWS Infra", "Days 5 - 8", "Terraform IAC deployment (VPC, RDS Multi-AZ, ElastiCache, ECS, S3, CloudFront, WAF)", "All AWS resources provisioned & security group rules verified"),
        ("Phase 3: Migration & Test", "Days 9 - 13", "Initial DB dump import, S3 media sync, staging deployment on ECS Fargate", "Full QA testing pass & session persistence validation across 5 nodes"),
        ("Phase 4: Load & Stress", "Days 14 - 16", "Performance benchmark, RDS failover simulation, ECS auto-scaling testing", "App handles 500 concurrent requests with <200ms latency"),
        ("Phase 5: Cutover & Go-Live", "Days 17 - 18", "DNS TTL reduction, final DB delta sync, Route 53 DNS switch to ALB", "Production live on AWS with zero data loss & monitoring active")
    ]
    
    for i, row in enumerate(roadmap, start=1):
        r_cells = road_tbl.rows[i].cells
        bg = "F8FAFC" if i % 2 == 1 else "FFFFFF"
        for j, val in enumerate(row):
            set_cell_background(r_cells[j], bg)
            set_cell_margins(r_cells[j], top=60, bottom=60, left=100, right=100)
            p = r_cells[j].paragraphs[0]
            r = p.add_run(val)
            r.font.size = Pt(9.5)
            r.font.color.rgb = TEXT_DARK
            if j == 0:
                r.bold = True

    set_table_borders(road_tbl, "CBD5E1")
    doc.add_paragraph()

    # 8. AWS Cost Estimation & Optimization
    add_h1("8. AWS Monthly Cost Estimation & Optimization")
    add_p("Below is an estimated monthly AWS expenditure projection based on medium-scale production workload in Asia Pacific (Mumbai ap-south-1 region):")

    cost_tbl = doc.add_table(rows=9, cols=3)
    cost_tbl.alignment = WD_TABLE_ALIGNMENT.CENTER
    c_headers = ["AWS Infrastructure Item", "Dimension / Quantity", "Est. Monthly Cost (USD)"]
    for j, h in enumerate(c_headers):
        set_cell_background(cost_tbl.rows[0].cells[j], "0B2545")
        p = cost_tbl.rows[0].cells[j].paragraphs[0]
        r = p.add_run(h)
        r.bold = True
        r.font.color.rgb = RGBColor(255, 255, 255)
        r.font.size = Pt(10)
        set_cell_margins(cost_tbl.rows[0].cells[j], top=80, bottom=80, left=100, right=100)

    costs = [
        ("AWS ECS Fargate", "2 Tasks (2 vCPU, 4GB RAM) running 24/7", "$76.00"),
        ("Amazon RDS MySQL", "db.m6g.large Multi-AZ + 100GB gp3 Storage", "$210.00"),
        ("Amazon ElastiCache Redis", "cache.m6g.large node", "$68.00"),
        ("Application Load Balancer", "1 ALB + LCU usage", "$25.00"),
        ("Amazon S3 & CloudFront", "250 GB Storage + 500 GB Data Transfer", "$35.00"),
        ("AWS WAF & CloudWatch Logs", "Web ACL + 20 GB Log storage & monitoring", "$22.00"),
        ("AWS Secrets Manager & SES", "Secret keys + 50,000 emails/mo", "$10.00"),
        ("ESTIMATED TOTAL", "Production Architecture (High Availability)", "~ $446.00 / month")
    ]

    for i, row in enumerate(costs, start=1):
        r_cells = cost_tbl.rows[i].cells
        is_total = (i == len(costs))
        bg = "E2E8F0" if is_total else ("F8FAFC" if i % 2 == 1 else "FFFFFF")
        for j, val in enumerate(row):
            set_cell_background(r_cells[j], bg)
            set_cell_margins(r_cells[j], top=70, bottom=70, left=100, right=100)
            p = r_cells[j].paragraphs[0]
            r = p.add_run(val)
            r.font.size = Pt(10 if is_total else 9.5)
            r.font.color.rgb = PRIMARY_COLOR if is_total else TEXT_DARK
            if j == 0 or is_total:
                r.bold = True

    set_table_borders(cost_tbl, "CBD5E1")
    doc.add_paragraph()

    add_h2("Cost Optimization Recommendations")
    add_bullet("AWS Savings Plans / Reserved Instances: ", "Purchasing a 1-year or 3-year Compute Savings Plan for ECS Fargate and RDS Reserved Instances will reduce compute/DB costs by up to 38% to 45%.")
    add_bullet("S3 Lifecycle Rules: ", "Configure automatic transition of older athlete test PDFs and historical logs to S3 Glacier Flexible Retrieval after 365 days to reduce storage costs by 80%.")

    # 9. Risk Management & Rollback Plan
    add_h1("9. Risk Management & Rollback Plan")
    add_p("To guarantee enterprise resilience during cutover, specific contingency actions have been established:")

    add_bullet("1. DNS Rollback Strategy: ", "The legacy server will remain running in read-only mode for 14 days post-migration. If a critical blocking bug occurs, DNS records in Route 53 can be instantly pointed back to the legacy server IP within 5 minutes.")
    add_bullet("2. Data Re-Sync Safety: ", "All database writes on AWS during the post-cutover period are logged to AWS RDS binary logs, enabling reverse delta export if rollback is ever triggered.")
    add_bullet("3. Post-Migration Monitoring: ", "AWS CloudWatch alarms will trigger SNS SMS/Email alerts if ALB 5xx errors exceed 1% or container memory utilization exceeds 85%.")

    # Save document
    doc.save(output_path)
    print(f"Document successfully created at: {output_path}")

if __name__ == "__main__":
    out = r"c:\Users\rahul\OneDrive\Desktop\ILitMySport_App\ILitMySport_AWS_Migration_Plan_and_Architecture.docx"
    generate_doc(out)
