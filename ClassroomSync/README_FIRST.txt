
ClassroomSync — Portable (Developer Console)
==========================================

This package gives you a working scaffold for the ClassroomSync server in portable mode.
You’ll add Apache + PHP, build the launcher EXE, and run.

Quick Start (10 minutes)
------------------------
1) Download Apache (Windows, x64):
   - Use Apache Lounge Apache 2.4 (x64). Extract to: binpache\ (so httpd.exe is under binpachein or binpache depending on the distribution)
   - Ensure the main config is at: binpache\conf\httpd.conf (typical layout is Apache24in\httpd.exe and Apache24\conf\httpd.conf — rename Apache24 to just 'apache' and place under bin\)

2) Download PHP 8.2 (Windows, x64, NTS — Non Thread Safe):
   - Extract to: bin\php   - Copy php.ini-production to php.ini and enable required extensions:
       extension_dir = "ext"
       extension = fileinfo
       extension = zip
       extension = gd

3) Build the launcher EXE (requires Go):
   - Install Go (https://go.dev/dl/)
   - Open PowerShell here and run:
       .\launcheruild.ps1
   - This creates: ClassroomSync.exe (console shows logs)

4) Run:
   - Double-click ClassroomSync.exe
   - It will:
     • Create C:\ClassroomSync with defaults (server_config.json, branding folder, etc.)
     • Probe port 8080 → 8081 → 8082
     • Patch bin\apache\conf\httpd.conf for your DOCROOT + PHP (FastCGI via mod_fcgid)
     • Schedule a daily backup at 17:00
     • Open your browser at http://localhost:<port>

Default Credentials & Security (dev)
------------------------------------
• Restore requires a teacher password; default is "admin" in server_config.json — change it in the Teacher Portal → Settings.
• All data lives in C:\ClassroomSync (db.json, uploads, backups, branding, server_config.json).

What’s included
---------------
• Teacher Portal "Server Status" card APIs: status, backup, restore, open data folder, LAN URL.
• Branding (logo + school name) endpoints and Login screen integration.
• Responsive UI scaffold for mobile.

Notes
-----
• This dev build uses Apache + PHP (FastCGI with php-cgi). That’s why PHP NTS build is recommended.
• If Apache’s conf differs, the launcher will append the required PHP FastCGI block at the end of httpd.conf.
• If you hit permissions issues, run PowerShell as Administrator for the first run (to allow Task Scheduler).

