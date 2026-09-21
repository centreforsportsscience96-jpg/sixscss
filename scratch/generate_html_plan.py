import os

html_content = """<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AWS Cloud Migration Plan & Architecture - ILitMySport</title>
    <style>
        :root {
            --primary: #0b2545;
            --secondary: #0284c7;
            --bg: #f8fafc;
            --surface: #ffffff;
            --text: #1e293b;
            --text-muted: #64748b;
            --border: #e2e8f0;
            --code-bg: #0f172a;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: var(--bg);
            color: var(--text);
            line-height: 1.6;
            margin: 0;
            padding: 40px 20px;
        }
        .container {
            max-width: 960px;
            margin: 0 auto;
            background: var(--surface);
            padding: 50px;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            border: 1px solid var(--border);
        }
        h1 {
            color: var(--primary);
            font-size: 2.2rem;
            margin-top: 0;
            border-bottom: 3px solid var(--secondary);
            padding-bottom: 12px;
        }
        h2 {
            color: var(--primary);
            font-size: 1.4rem;
            margin-top: 32px;
            border-bottom: 1px solid var(--border);
            padding-bottom: 6px;
        }
        h3 {
            color: var(--secondary);
            font-size: 1.15rem;
            margin-top: 24px;
        }
        p, li {
            font-size: 1rem;
            color: var(--text);
        }
        .meta-box {
            background: #f1f5f9;
            border-left: 4px solid var(--secondary);
            padding: 16px 20px;
            border-radius: 0 8px 8px 0;
            margin-bottom: 30px;
        }
        .meta-box table {
            width: 100%;
            border-collapse: collapse;
        }
        .meta-box td {
            padding: 4px 8px;
            font-size: 0.95rem;
        }
        .meta-box td.label {
            font-weight: bold;
            color: var(--primary);
            width: 180px;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            font-size: 0.95rem;
        }
        table.data-table th {
            background-color: var(--primary);
            color: #ffffff;
            text-align: left;
            padding: 12px 16px;
            font-weight: 600;
        }
        table.data-table td {
            padding: 10px 16px;
            border-bottom: 1px solid var(--border);
        }
        table.data-table tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .callout {
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            border-left: 5px solid #2563eb;
            padding: 16px;
            border-radius: 8px;
            margin: 20px 0;
        }
        .callout-title {
            font-weight: bold;
            color: #1e40af;
            margin-bottom: 4px;
        }
        pre {
            background: var(--code-bg);
            color: #38bdf8;
            padding: 20px;
            border-radius: 10px;
            overflow-x: auto;
            font-family: "Consolas", "Courier New", monospace;
            font-size: 0.9rem;
            line-height: 1.5;
        }
        code {
            background: #e2e8f0;
            color: #0f172a;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 0.9em;
            font-family: monospace;
        }
        pre code {
            background: transparent;
            color: inherit;
            padding: 0;
        }
        ul {
            padding-left: 24px;
        }
        li {
            margin-bottom: 8px;
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 0.8rem;
            font-weight: bold;
            background: #e0f2fe;
            color: #0369a1;
        }
        @media print {
            body { background: #fff; padding: 0; }
            .container { box-shadow: none; border: none; padding: 0; }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>AWS Cloud Migration Plan & Architecture Specification</h1>
        <p><strong>Target Application:</strong> ILitMySport (Sports Science, Athlete Management & Clinical ERP Platform)</p>
        
        <div class="meta-box">
            <table>
                <tr>
                    <td class="label">Document Type:</td>
                    <td>Cloud Infrastructure Architecture & Migration Strategy</td>
                </tr>
                <tr>
                    <td class="label">Prepared For:</td>
                    <td>ILitMySport Engineering & Leadership Team</td>
                </tr>
                <tr>
                    <td class="label">Target Cloud Provider:</td>
                    <td>Amazon Web Services (AWS) - High Availability Multi-AZ</td>
                </tr>
                <tr>
                    <td class="label">Version & Date:</td>
                    <td>Version 1.0 (Final) | September 2026</td>
                </tr>
            </table>
        </div>

        <h2>1. Executive Summary</h2>
        <p>The <strong>ILitMySport</strong> application is a comprehensive sports science, athlete management, clinical physio, biomechanics evaluation, and departmental ERP suite. Currently hosted on a monolithic single-server setup, the platform faces challenges in scalability, session persistence, distributed file storage, security compliance, and high availability.</p>
        <p>This document outlines the end-to-end cloud migration strategy to transition ILitMySport to Amazon Web Services (AWS). The proposed architecture replaces stateful single-server dependencies with cloud-native, highly available, auto-scaling, and secure AWS infrastructure.</p>
        
        <h3>Key Migration Objectives</h3>
        <ul>
            <li><strong>Zero/Minimal Downtime Cutover:</strong> Execute database and file synchronization with minimal disruption to ongoing operations.</li>
            <li><strong>High Availability & Fault Tolerance:</strong> Multi-Availability Zone (Multi-AZ) architecture for compute, database, and caching layers with 99.99% uptime SLA.</li>
            <li><strong>Elastic Scalability:</strong> Auto-scaling web nodes capable of absorbing traffic spikes during peak testing sessions and athlete assessments.</li>
            <li><strong>Stateless Application Decoupling:</strong> Offloading session management to Amazon ElastiCache (Redis) and file storage to Amazon S3 + CloudFront CDN.</li>
            <li><strong>Enterprise Security & Compliance:</strong> VPC isolation, AWS WAF, encryption at rest and in transit, and centralized secrets management.</li>
        </ul>

        <h2>2. Codebase Audit & Architectural Assessment</h2>
        <p>A rigorous audit of the ILitMySport codebase (360+ files) was performed to identify technical debt, dependencies, and tight couplings that must be modernized during the cloud transition.</p>

        <table class="data-table">
            <thead>
                <tr>
                    <th>Component</th>
                    <th>Current Implementation</th>
                    <th>AWS Migration Target & Action</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>Web / App Layer</strong></td>
                    <td>Monolithic PHP (v7.4/8.x) on Apache/Nginx web server</td>
                    <td>AWS ECS Fargate (Containerized PHP-FPM + Nginx) behind ALB</td>
                </tr>
                <tr>
                    <td><strong>Database</strong></td>
                    <td>MySQL / MariaDB (<code>ilitmysport_sportdb</code>) with JSON columns & FKs</td>
                    <td>Amazon RDS for MySQL (Multi-AZ Instance with Read Replicas)</td>
                </tr>
                <tr>
                    <td><strong>Session Storage</strong></td>
                    <td>Local file-based sessions (<code>.sessions/</code> directory on disk)</td>
                    <td>Amazon ElastiCache for Redis (Centralized, persistent session cache)</td>
                </tr>
                <tr>
                    <td><strong>File Uploads / Assets</strong></td>
                    <td>Local disk storage (<code>uploads/</code>, <code>documents/</code>, <code>biomech/</code>)</td>
                    <td>Amazon S3 Bucket + Amazon CloudFront CDN (Private, encrypted)</td>
                </tr>
                <tr>
                    <td><strong>Scheduled Jobs</strong></td>
                    <td>Local server crontab (<code>cron_attendance_check.php</code>, notifications)</td>
                    <td>Amazon EventBridge Rules triggering AWS Lambda / ECS Scheduled Tasks</td>
                </tr>
                <tr>
                    <td><strong>Email Infrastructure</strong></td>
                    <td>Direct cPanel SMTP (<code>mail.ilitmysport.com</code>) via PHPMailer</td>
                    <td>Amazon SES (Simple Email Service) with DKIM/SPF & SNS topic alerts</td>
                </tr>
            </tbody>
        </table>

        <h3>Critical Code Refactoring Prerequisites</h3>
        <ul>
            <li><strong>Hardcoded Database Credentials:</strong> DB connection parameters are currently hardcoded across 40+ PHP files (e.g., <code>export_it_staff_attendance.php</code>, <code>get_athlete_info.php</code>). These will be refactored into a single <code>config/db.php</code> singleton reading environment variables injected from AWS Secrets Manager.</li>
            <li><strong>Stateful Local File Storage:</strong> Files uploaded via <code>move_uploaded_file()</code> (profile photos, medical certificates, biomechanics PDFs) will be refactored to stream directly to Amazon S3 via the AWS SDK for PHP.</li>
            <li><strong>Local Disk Session Storage:</strong> <code>session_init.php</code> writes session files locally into <code>.sessions/</code>. Session storage handler will be switched to Redis.</li>
        </ul>

        <div class="callout">
            <div class="callout-title">🔒 SECURITY ALERT</div>
            Hardcoded credentials checked into source control present a severe security risk. In Phase 1 of migration, all database and SMTP passwords will be purged from source code and stored in AWS Secrets Manager.
        </div>

        <h2>3. Proposed Target AWS Architecture</h2>
        <p>The target AWS architecture is engineered for multi-tier isolation, zero single points of failure, automated scaling, and enterprise-grade security.</p>

        <pre>[ Users / Mobile / Web Clients ]
             │
             ▼
[ AWS WAF (Web Application Firewall) & Route 53 DNS ]
             │
             ▼
[ Amazon CloudFront CDN ] ─── (Static Assets & Public Media) ───► [ Amazon S3 Private Bucket ]
             │
             ▼
[ Application Load Balancer (ALB) ] (SSL Termination via ACM)
             │
    ┌────────┴────────┐  (VPC Private Subnets - Multi-AZ)
    ▼                 ▼
[ ECS Task (AZ-1) ]  [ ECS Task (AZ-2) ]  ◄── (Auto Scaling Fargate Tasks: Nginx + PHP-FPM)
    │                 │
    ├─────────────────┼──────────────────┐
    ▼                 ▼                  ▼
[ Amazon RDS MySQL ]  [ Amazon ElastiCache ]  [ AWS Secrets Manager / SES / S3 ]
 (Multi-AZ Standby)    (Redis Session Cache)</pre>

        <h3>Detailed Architecture Breakdown by Tier</h3>
        <ul>
            <li><strong>1. Networking & VPC Infrastructure:</strong> Dedicated VPC (10.0.0.0/16) spanning 2 Availability Zones. Public subnets host ALB and NAT Gateways. Private Application subnets host ECS Fargate containers. Isolated Data subnets host RDS MySQL and ElastiCache Redis clusters.</li>
            <li><strong>2. Compute Tier (AWS ECS Fargate):</strong> Dockerized Nginx 1.25 + PHP-FPM 8.2 containers. Target Tracking Auto Scaling dynamically adds/removes tasks based on CPU (>70%) and active connection metrics.</li>
            <li><strong>3. Database Tier (Amazon RDS for MySQL):</strong> Engine: MySQL 8.0 Multi-AZ deployment. Primary master node with synchronous replication to Standby node in secondary AZ. Automated daily snapshots, point-in-time recovery (PITR) up to 35 days, and storage auto-scaling up to 1 TB.</li>
            <li><strong>4. Caching & Session Tier (Amazon ElastiCache Redis):</strong> Managed Redis cluster running in Private Data Subnets. Provides sub-millisecond session state lookup for PHP sessions and frequent database queries.</li>
            <li><strong>5. Object Storage & CDN Tier (Amazon S3 + CloudFront):</strong> S3 bucket <code>ilitmysport-media-prod</code> with SSE-S3 AES-256 encryption. CloudFront CDN distributes cached assets globally with low latency.</li>
            <li><strong>6. Email & Communications (Amazon SES):</strong> Amazon SES handles transactional emails (registration confirmations, passwords, invoices, reports) replacing cPanel SMTP.</li>
        </ul>

        <h2>4. AWS Services & Component Specifications</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>AWS Service</th>
                    <th>Configuration Specification</th>
                    <th>Role & Purpose</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>AWS VPC</strong></td>
                    <td>10.0.0.0/16 | 2 AZs | 2 Public, 2 Private App, 2 Isolated DB Subnets</td>
                    <td>Network perimeter isolation and subnet routing</td>
                </tr>
                <tr>
                    <td><strong>AWS ALB</strong></td>
                    <td>Application Load Balancer with HTTP->HTTPS redirect & SSL via ACM</td>
                    <td>Traffic distribution and SSL/TLS termination</td>
                </tr>
                <tr>
                    <td><strong>AWS ECS Fargate</strong></td>
                    <td>2 vCPU / 4 GB RAM per task | Min Tasks: 2, Max Tasks: 10</td>
                    <td>Container execution for Nginx + PHP-FPM web runtime</td>
                </tr>
                <tr>
                    <td><strong>Amazon RDS MySQL</strong></td>
                    <td>db.m6g.large (Multi-AZ) | 100 GB gp3 SSD (Autoscaling to 1TB)</td>
                    <td>Relational database hosting ilitmysport_sportdb</td>
                </tr>
                <tr>
                    <td><strong>Amazon ElastiCache</strong></td>
                    <td>cache.m6g.large Redis Cluster | Multi-AZ with Automatic Failover</td>
                    <td>Session persistence and high-speed dynamic data cache</td>
                </tr>
                <tr>
                    <td><strong>Amazon S3</strong></td>
                    <td>Private Bucket | Versioning Enabled | Lifecycle Rule to Glacier</td>
                    <td>Durable storage for medical docs, biomech reports, avatars</td>
                </tr>
                <tr>
                    <td><strong>Amazon CloudFront</strong></td>
                    <td>Price Class 200 | Origin Access Control (OAC) | Custom SSL Domain</td>
                    <td>Fast static content delivery & S3 asset streaming</td>
                </tr>
                <tr>
                    <td><strong>AWS Secrets Manager</strong></td>
                    <td>KMS Encrypted Secret Keys for DB credentials & Mailer keys</td>
                    <td>Secure environment variable injection into ECS tasks</td>
                </tr>
            </tbody>
        </table>

        <h2>5. Application Modernization & Code Refactoring</h2>
        
        <h3>1. Centralized Database Connection Factory</h3>
        <pre><code>&lt;?php
// config/db.php - Centralized Database Connection Factory
class Database {
    private static $instance = null;
    public static function getConnection() {
        if (self::$instance === null) {
            $host = getenv('DB_HOST') ?: '127.0.0.1';
            $user = getenv('DB_USER') ?: 'ilitmysport_admin';
            $pass = getenv('DB_PASS') ?: '';
            $name = getenv('DB_NAME') ?: 'ilitmysport_sportdb';
            $port = getenv('DB_PORT') ?: 3306;
            self::$instance = new mysqli($host, $user, $pass, $name, $port);
            if (self::$instance-&gt;connect_error) {
                throw new Exception('DB Connection Error: ' . self::$instance-&gt;connect_error);
            }
            self::$instance-&gt;set_charset('utf8mb4');
        }
        return self::$instance;
    }
}</code></pre>

        <h3>2. Amazon S3 Upload Adapter</h3>
        <p>All file upload entrypoints (<code>save_my_profile.php</code>, <code>submit_data.php</code>, <code>save_leave_application.php</code>, <code>biomech_upload.php</code>) will be updated to use an S3 Storage Helper utilizing the AWS SDK for PHP v3:</p>
        <ul>
            <li><strong>Legacy logic:</strong> <code>move_uploaded_file($tmp, 'uploads/' . $filename);</code></li>
            <li><strong>Modernized logic:</strong> <code>S3Storage::uploadFile($tmp, 'uploads/' . $filename, $mimeType);</code></li>
        </ul>

        <h3>3. Redis Session Handler Integration</h3>
        <p>Update <code>includes/session_init.php</code> to utilize Redis session handler when running in AWS environment:</p>
        <pre><code>ini_set('session.save_handler', 'redis');
ini_set('session.save_path', getenv('REDIS_ENDPOINT'));</code></pre>

        <h2>6. Implementation Roadmap & Cutover Plan</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Phase</th>
                    <th>Duration</th>
                    <th>Key Deliverables & Tasks</th>
                    <th>Sign-off Criteria</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>Phase 1: Refactoring</strong></td>
                    <td>Days 1 - 4</td>
                    <td>Code refactoring (db.php, S3 helper, Redis session), Docker container creation</td>
                    <td>All unit tests & local Docker build passing cleanly</td>
                </tr>
                <tr>
                    <td><strong>Phase 2: AWS Infra</strong></td>
                    <td>Days 5 - 8</td>
                    <td>Terraform IaC deployment (VPC, RDS Multi-AZ, ElastiCache, ECS, S3, CloudFront, WAF)</td>
                    <td>All AWS resources provisioned & security group rules verified</td>
                </tr>
                <tr>
                    <td><strong>Phase 3: Migration & Test</strong></td>
                    <td>Days 9 - 13</td>
                    <td>Initial DB dump import, S3 media sync, staging deployment on ECS Fargate</td>
                    <td>Full QA testing pass & session persistence validation across 5 nodes</td>
                </tr>
                <tr>
                    <td><strong>Phase 4: Load & Stress</strong></td>
                    <td>Days 14 - 16</td>
                    <td>Performance benchmark, RDS failover simulation, ECS auto-scaling testing</td>
                    <td>App handles 500 concurrent requests with &lt;200ms latency</td>
                </tr>
                <tr>
                    <td><strong>Phase 5: Cutover & Go-Live</strong></td>
                    <td>Days 17 - 18</td>
                    <td>DNS TTL reduction, final DB delta sync, Route 53 DNS switch to ALB</td>
                    <td>Production live on AWS with zero data loss & monitoring active</td>
                </tr>
            </tbody>
        </table>

        <h2>7. AWS Monthly Cost Estimation</h2>
        <table class="data-table">
            <thead>
                <tr>
                    <th>AWS Infrastructure Item</th>
                    <th>Dimension / Quantity</th>
                    <th>Est. Monthly Cost (USD)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>AWS ECS Fargate</strong></td>
                    <td>2 Tasks (2 vCPU, 4GB RAM) running 24/7</td>
                    <td>$76.00</td>
                </tr>
                <tr>
                    <td><strong>Amazon RDS MySQL</strong></td>
                    <td>db.m6g.large Multi-AZ + 100GB gp3 Storage</td>
                    <td>$210.00</td>
                </tr>
                <tr>
                    <td><strong>Amazon ElastiCache Redis</strong></td>
                    <td>cache.m6g.large node</td>
                    <td>$68.00</td>
                </tr>
                <tr>
                    <td><strong>Application Load Balancer</strong></td>
                    <td>1 ALB + LCU usage</td>
                    <td>$25.00</td>
                </tr>
                <tr>
                    <td><strong>Amazon S3 & CloudFront</strong></td>
                    <td>250 GB Storage + 500 GB Data Transfer</td>
                    <td>$35.00</td>
                </tr>
                <tr>
                    <td><strong>AWS WAF & CloudWatch Logs</strong></td>
                    <td>Web ACL + 20 GB Log storage & monitoring</td>
                    <td>$22.00</td>
                </tr>
                <tr>
                    <td><strong>AWS Secrets Manager & SES</strong></td>
                    <td>Secret keys + 50,000 emails/mo</td>
                    <td>$10.00</td>
                </tr>
                <tr style="background-color: #e2e8f0; font-weight: bold;">
                    <td><strong>ESTIMATED TOTAL</strong></td>
                    <td>Production Architecture (High Availability)</td>
                    <td>~ $446.00 / month</td>
                </tr>
            </tbody>
        </table>

        <h2>8. Risk Management & Rollback Plan</h2>
        <ul>
            <li><strong>1. DNS Rollback Strategy:</strong> The legacy server will remain running in read-only mode for 14 days post-migration. If a critical blocking bug occurs, DNS records in Route 53 can be pointed back to the legacy server IP within 5 minutes.</li>
            <li><strong>2. Data Re-Sync Safety:</strong> All database writes on AWS during the post-cutover period are logged to AWS RDS binary logs, enabling reverse delta export if rollback is ever triggered.</li>
            <li><strong>3. Post-Migration Monitoring:</strong> AWS CloudWatch alarms will trigger SNS SMS/Email alerts if ALB 5xx errors exceed 1% or container memory utilization exceeds 85%.</li>
        </ul>
    </div>
</body>
</html>
"""

html_path = r"c:\Users\rahul\OneDrive\Desktop\ILitMySport_App\ILitMySport_AWS_Migration_Plan_and_Architecture.html"
with open(html_path, "w", encoding="utf-8") as f:
    f.write(html_content)

print("HTML document generated successfully at:", html_path)
