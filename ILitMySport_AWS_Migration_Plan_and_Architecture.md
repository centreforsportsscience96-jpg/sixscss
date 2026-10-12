# AWS Cloud Migration Plan & Architecture Specification

**Target Application:** ILitMySport (Sports Science, Athlete Management & Clinical ERP Platform)

| Field | Value |
|---|---|
| **Document Type** | Cloud Infrastructure Architecture & Migration Strategy |
| **Prepared For** | ILitMySport Engineering & Leadership Team |
| **Target Cloud Provider** | Amazon Web Services (AWS) - High Availability Multi-AZ |
| **Version & Date** | Version 1.0 (Final) \| September 2026 |

---

## 1. Executive Summary

The **ILitMySport** application is a comprehensive sports science, athlete management, clinical physio, biomechanics evaluation, and departmental ERP suite. Currently hosted on a monolithic single-server setup, the platform faces challenges in scalability, session persistence, distributed file storage, security compliance, and high availability.

This document outlines the end-to-end cloud migration strategy to transition ILitMySport to Amazon Web Services (AWS). The proposed architecture replaces stateful single-server dependencies with cloud-native, highly available, auto-scaling, and secure AWS infrastructure.

### Key Migration Objectives
- **Zero/Minimal Downtime Cutover:** Execute database and file synchronization with minimal disruption to ongoing operations.
- **High Availability & Fault Tolerance:** Multi-Availability Zone (Multi-AZ) architecture for compute, database, and caching layers with 99.99% uptime SLA.
- **Elastic Scalability:** Auto-scaling web nodes capable of absorbing traffic spikes during peak testing sessions and athlete assessments.
- **Stateless Application Decoupling:** Offloading session management to Amazon ElastiCache (Redis) and file storage to Amazon S3 + CloudFront CDN.
- **Enterprise Security & Compliance:** VPC isolation, AWS WAF, encryption at rest and in transit, and centralized secrets management.

---

## 2. Codebase Audit & Architectural Assessment

A rigorous audit of the ILitMySport codebase (360+ files) was performed to identify technical debt, dependencies, and tight couplings that must be modernized during the cloud transition.

### Technical Profile Summary

| Component | Current Implementation | AWS Migration Target & Action |
|---|---|---|
| **Web / App Layer** | Monolithic PHP (v7.4/8.x) on Apache/Nginx web server | AWS ECS Fargate (Containerized PHP-FPM + Nginx) behind ALB |
| **Database** | MySQL / MariaDB (`ilitmysport_sportdb`) with JSON columns & FKs | Amazon RDS for MySQL (Multi-AZ Instance with Read Replicas) |
| **Session Storage** | Local file-based sessions (`.sessions/` directory on disk) | Amazon ElastiCache for Redis (Centralized, persistent session cache) |
| **File Uploads / Assets** | Local disk storage (`uploads/`, `documents/`, `biomech/`) | Amazon S3 Bucket + Amazon CloudFront CDN (Private, encrypted) |
| **Scheduled Jobs** | Local server crontab (`cron_attendance_check.php`, notifications) | Amazon EventBridge Rules triggering AWS Lambda / ECS Scheduled Tasks |
| **Email Infrastructure** | Direct cPanel SMTP (`mail.ilitmysport.com`) via PHPMailer | Amazon SES (Simple Email Service) with DKIM/SPF & SNS topic alerts |

### Critical Code Refactoring Prerequisites
- **Hardcoded Database Credentials:** DB connection parameters are currently hardcoded across 40+ PHP files (e.g., `export_it_staff_attendance.php`, `get_athlete_info.php`). These will be refactored into a single `config/db.php` singleton reading environment variables injected from AWS Secrets Manager.
- **Stateful Local File Storage:** Files uploaded via `move_uploaded_file()` (profile photos, medical certificates, biomechanics PDFs) will be refactored to stream directly to Amazon S3 via the AWS SDK for PHP.
- **Local Disk Session Storage:** `session_init.php` writes session files locally into `.sessions/`. Session storage handler will be switched to Redis.

> [!WARNING]
> **SECURITY ALERT:** Hardcoded credentials checked into source control present a severe security risk. In Phase 1 of migration, all database and SMTP passwords will be purged from source code and stored in AWS Secrets Manager.

---

## 3. Proposed Target AWS Architecture

```
[ Users / Mobile / Web Clients ]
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
 (Multi-AZ Standby)    (Redis Session Cache)
```

### Detailed Architecture Breakdown by Tier
- **1. Networking & VPC Infrastructure:** Dedicated VPC (`10.0.0.0/16`) spanning 2 Availability Zones. Public subnets host ALB and NAT Gateways. Private Application subnets host ECS Fargate containers. Isolated Data subnets host RDS MySQL and ElastiCache Redis clusters.
- **2. Compute Tier (AWS ECS Fargate):** Dockerized Nginx 1.25 + PHP-FPM 8.2 containers. Target Tracking Auto Scaling dynamically adds/removes tasks based on CPU (>70%) and active connection metrics.
- **3. Database Tier (Amazon RDS for MySQL):** Engine: MySQL 8.0 Multi-AZ deployment. Primary master node with synchronous replication to Standby node in secondary AZ. Automated daily snapshots, point-in-time recovery (PITR) up to 35 days, and storage auto-scaling up to 1 TB.
- **4. Caching & Session Tier (Amazon ElastiCache Redis):** Managed Redis cluster running in Private Data Subnets. Provides sub-millisecond session state lookup for PHP sessions and frequent database queries.
- **5. Object Storage & CDN Tier (Amazon S3 + CloudFront):** S3 bucket `ilitmysport-media-prod` with SSE-S3 AES-256 encryption. CloudFront CDN distributes cached assets globally with low latency.
- **6. Email & Communications (Amazon SES):** Amazon SES handles transactional emails (registration confirmations, passwords, invoices, reports) replacing cPanel SMTP.

---

## 4. AWS Services & Component Specifications

| AWS Service | Configuration Specification | Role & Purpose |
|---|---|---|
| **AWS VPC** | `10.0.0.0/16` \| 2 AZs \| 2 Public, 2 Private App, 2 Isolated DB Subnets | Network perimeter isolation and subnet routing |
| **AWS ALB** | Application Load Balancer with HTTP->HTTPS redirect & SSL via ACM | Traffic distribution and SSL/TLS termination |
| **AWS ECS Fargate** | 2 vCPU / 4 GB RAM per task \| Min Tasks: 2, Max Tasks: 10 | Container execution for Nginx + PHP-FPM web runtime |
| **Amazon RDS MySQL** | `db.m6g.large` (Multi-AZ) \| 100 GB gp3 SSD (Autoscaling to 1TB) | Relational database hosting `ilitmysport_sportdb` |
| **Amazon ElastiCache** | `cache.m6g.large` Redis Cluster \| Multi-AZ with Automatic Failover | Session persistence and high-speed dynamic data cache |
| **Amazon S3** | Private Bucket \| Versioning Enabled \| Lifecycle Rule to Glacier | Durable storage for medical docs, biomech reports, avatars |
| **Amazon CloudFront** | Price Class 200 \| Origin Access Control (OAC) \| Custom SSL Domain | Fast static content delivery & S3 asset streaming |
| **AWS Secrets Manager** | KMS Encrypted Secret Keys for DB credentials & Mailer keys | Secure environment variable injection into ECS tasks |

---

## 5. Application Modernization & Code Refactoring

### 1. Centralized Database Connection Factory
```php
<?php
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
            if (self::$instance->connect_error) {
                throw new Exception('DB Connection Error: ' . self::$instance->connect_error);
            }
            self::$instance->set_charset('utf8mb4');
        }
        return self::$instance;
    }
}
```

### 2. Amazon S3 Upload Adapter
All file upload entrypoints (`save_my_profile.php`, `submit_data.php`, `save_leave_application.php`, `biomech_upload.php`) will be updated to use an S3 Storage Helper utilizing the AWS SDK for PHP v3:
- **Legacy logic:** `move_uploaded_file($tmp, 'uploads/' . $filename);`
- **Modernized logic:** `S3Storage::uploadFile($tmp, 'uploads/' . $filename, $mimeType);`

### 3. Redis Session Handler Integration
Update `includes/session_init.php` to utilize Redis session handler when running in AWS environment:
```php
ini_set('session.save_handler', 'redis');
ini_set('session.save_path', getenv('REDIS_ENDPOINT'));
```

---

## 6. Implementation Roadmap & Cutover Plan

| Phase | Duration | Key Deliverables & Tasks | Sign-off Criteria |
|---|---|---|---|
| **Phase 1: Refactoring** | Days 1 - 4 | Code refactoring (db.php, S3 helper, Redis session), Docker container creation | All unit tests & local Docker build passing cleanly |
| **Phase 2: AWS Infra** | Days 5 - 8 | Terraform IaC deployment (VPC, RDS Multi-AZ, ElastiCache, ECS, S3, CloudFront, WAF) | All AWS resources provisioned & security group rules verified |
| **Phase 3: Migration & Test** | Days 9 - 13 | Initial DB dump import, S3 media sync, staging deployment on ECS Fargate | Full QA testing pass & session persistence validation across 5 nodes |
| **Phase 4: Load & Stress** | Days 14 - 16 | Performance benchmark, RDS failover simulation, ECS auto-scaling testing | App handles 500 concurrent requests with <200ms latency |
| **Phase 5: Cutover & Go-Live** | Days 17 - 18 | DNS TTL reduction, final DB delta sync, Route 53 DNS switch to ALB | Production live on AWS with zero data loss & monitoring active |

---

## 7. AWS Monthly Cost Estimation

| AWS Infrastructure Item | Dimension / Quantity | Est. Monthly Cost (USD) |
|---|---|---|
| **AWS ECS Fargate** | 2 Tasks (2 vCPU, 4GB RAM) running 24/7 | $76.00 |
| **Amazon RDS MySQL** | `db.m6g.large` Multi-AZ + 100GB gp3 Storage | $210.00 |
| **Amazon ElastiCache Redis** | `cache.m6g.large` node | $68.00 |
| **Application Load Balancer** | 1 ALB + LCU usage | $25.00 |
| **Amazon S3 & CloudFront** | 250 GB Storage + 500 GB Data Transfer | $35.00 |
| **AWS WAF & CloudWatch Logs** | Web ACL + 20 GB Log storage & monitoring | $22.00 |
| **AWS Secrets Manager & SES** | Secret keys + 50,000 emails/mo | $10.00 |
| **ESTIMATED TOTAL** | **Production Architecture (High Availability)** | **~ $446.00 / month** |

---

## 8. Risk Management & Rollback Plan

- **1. DNS Rollback Strategy:** The legacy server will remain running in read-only mode for 14 days post-migration. If a critical blocking bug occurs, DNS records in Route 53 can be pointed back to the legacy server IP within 5 minutes.
- **2. Data Re-Sync Safety:** All database writes on AWS during the post-cutover period are logged to AWS RDS binary logs, enabling reverse delta export if rollback is ever triggered.
- **3. Post-Migration Monitoring:** AWS CloudWatch alarms will trigger SNS SMS/Email alerts if ALB 5xx errors exceed 1% or container memory utilization exceeds 85%.
