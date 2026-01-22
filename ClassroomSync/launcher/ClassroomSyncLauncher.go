
package main

import (
    "bytes"
    "encoding/json"
    "fmt"
    "io/ioutil"
    "net"
    "os"
    "os/exec"
    "path/filepath"
    "regexp"
    "strings"
    "time"
)

type ServerConfig struct {
    SchoolName         string `json:"school_name"`
    Port               int    `json:"port"`
    AutoBackupTime     string `json:"auto_backup_time"` // e.g., "17:00"
    BackupRetention    int    `json:"backup_retention"`
    DataFolder         string `json:"data_folder"`
    LanAdvertise       bool   `json:"lan_advertise"`
    RequireTeacherPass bool   `json:"require_teacher_password"`
    TeacherPassword    string `json:"teacher_password"`
}

func fileExists(p string) bool {
    _, err := os.Stat(p)
    return err == nil
}

func nextFreePort(candidates []int) int {
    for _, p := range candidates {
        ln, err := net.Listen("tcp", fmt.Sprintf(":%d", p))
        if err == nil {
            ln.Close()
            return p
        }
    }
    return 0
}

func ensureDirs(dataDir string) {
    os.MkdirAll(dataDir, 0755)
    os.MkdirAll(filepath.Join(dataDir, "backups"), 0755)
    os.MkdirAll(filepath.Join(dataDir, "uploads"), 0755)
    os.MkdirAll(filepath.Join(dataDir, "branding"), 0755)
    os.MkdirAll(filepath.Join(dataDir, "runtime"), 0755)
}

func ensureConfig(cfgPath string) (*ServerConfig, error) {
    def := &ServerConfig{
        SchoolName:         "Your School Name",
        Port:               8080,
        AutoBackupTime:     "17:00",
        BackupRetention:    14,
        DataFolder:         `C:\\ClassroomSync`,
        LanAdvertise:       true,
        RequireTeacherPass: true,
        TeacherPassword:    "admin",
    }
    if !fileExists(cfgPath) {
        ensureDirs(def.DataFolder)
        b, _ := json.MarshalIndent(def, "", "  ")
        if err := os.WriteFile(cfgPath, b, 0644); err != nil {
            return nil, err
        }
        return def, nil
    }
    b, err := os.ReadFile(cfgPath)
    if err != nil {
        return nil, err
    }
    var cfg ServerConfig
    if err := json.Unmarshal(b, &cfg); err != nil {
        return nil, err
    }
    ensureDirs(cfg.DataFolder)
    return &cfg, nil
}

func saveConfig(cfg *ServerConfig, cfgPath string) {
    b, _ := json.MarshalIndent(cfg, "", "  ")
    _ = os.WriteFile(cfgPath, b, 0644)
}

func patchApacheConf(apacheConf, docroot, phpDir string, port int) error {
    raw, err := os.ReadFile(apacheConf)
    if err != nil {
        return fmt.Errorf("Apache conf missing at %s: %w", apacheConf, err)
    }
    txt := string(raw)

    // Replace Listen
    reListen := regexp.MustCompile(`(?m)^\s*Listen\s+\d+`)
    if reListen.MatchString(txt) {
        txt = reListen.ReplaceAllString(txt, fmt.Sprintf("Listen %d", port))
    } else {
        txt = fmt.Sprintf("Listen %d\n", port) + txt
    }

    // Capture old DocumentRoot
    reDoc := regexp.MustCompile(`(?m)^\s*DocumentRoot\s+"([^"]+)"`)
    var oldRoot string
    if m := reDoc.FindStringSubmatch(txt); len(m) == 2 {
        oldRoot = m[1]
        txt = reDoc.ReplaceAllString(txt, fmt.Sprintf("DocumentRoot \"%s\"", filepath.ToSlash(docroot)))
    } else {
        // No DocumentRoot line found; prepend one
        txt = fmt.Sprintf("DocumentRoot \"%s\"\n", filepath.ToSlash(docroot)) + txt
    }

    // Replace matching <Directory "oldRoot">
    if oldRoot != "" {
        reDir := regexp.MustCompile(regexp.QuoteMeta("<Directory \""+oldRoot+"\">"))
        if reDir.MatchString(txt) {
            txt = reDir.ReplaceAllString(txt, fmt.Sprintf("<Directory \"%s\">", filepath.ToSlash(docroot)))
        }
    }

    // Ensure DirectoryIndex includes index.php
    reIdx := regexp.MustCompile(`(?m)^\s*DirectoryIndex\s+(.+)$`)
    if reIdx.MatchString(txt) {
        txt = reIdx.ReplaceAllStringFunc(txt, func(line string) string {
            if strings.Contains(line, "index.php") { return line }
            return line + " index.php"
        })
    } else {
        txt += "\nDirectoryIndex index.php index.html\n"
    }

    // Ensure LoadModule fcgid_module is present
    if !strings.Contains(txt, "fcgid_module") {
        // insert after last LoadModule line
        reLM := regexp.MustCompile(`(?m)^\s*LoadModule\s+.*$`)
        locs := reLM.FindAllStringIndex(txt, -1)
        if len(locs) > 0 {
            last := locs[len(locs)-1][1]
            txt = txt[:last] + "\nLoadModule fcgid_module modules/mod_fcgid.so\n" + txt[last:]
        } else {
            txt = "LoadModule fcgid_module modules/mod_fcgid.so\n" + txt
        }
    }

    // Append FastCGI PHP block if missing
    if !strings.Contains(strings.ToLower(txt), "fcgidwrapper") {
        block := bytes.NewBuffer(nil)
        block.WriteString("\n# --- ClassroomSync PHP FastCGI ---\n")
        block.WriteString(fmt.Sprintf("FcgidInitialEnv PHPRC \"%s\"\n", filepath.ToSlash(phpDir)))
        block.WriteString("FcgidIOTimeout 120\n")
        block.WriteString("<IfModule fcgid_module>\n")
        block.WriteString("  AddHandler fcgid-script .php\n")
        block.WriteString(fmt.Sprintf("  FcgidWrapper \"%s/php-cgi.exe\" .php\n", filepath.ToSlash(phpDir)))
        block.WriteString("</IfModule>\n")
        block.WriteString(fmt.Sprintf("<Directory \"%s\">\n", filepath.ToSlash(docroot)))
        block.WriteString("  Options Indexes FollowSymLinks ExecCGI\n  AllowOverride All\n  Require all granted\n</Directory>\n")
        txt += "\n" + block.String()
    }

    return os.WriteFile(apacheConf, []byte(txt), 0644)
}

func writeBackupScript(psPath string, port int) error {
    content := fmt.Sprintf(`try {
  Invoke-WebRequest -Uri "http://localhost:%d/api/backup/run?schedule=true" -UseBasicParsing -TimeoutSec 120 | Out-Null
} catch { }
`, port)
    return os.WriteFile(psPath, []byte(content), 0644)
}

func scheduleBackupTask(psPath, timeHM string) error {
    taskName := "ClassroomSyncDailyBackup"
    exec.Command("schtasks", "/Delete", "/TN", taskName, "/F").Run()
    cmd := exec.Command("schtasks", "/Create", "/SC", "DAILY", "/TN", taskName, "/TR",
        fmt.Sprintf(`powershell -ExecutionPolicy Bypass -File "%s"`, psPath),
        "/ST", timeHM)
    return cmd.Run()
}

func main() {
    exe, _ := os.Executable()
    exeDir := filepath.Dir(exe)

    dataDir := `C:\\ClassroomSync`
    cfgPath := filepath.Join(dataDir, "server_config.json")
    cfg, err := ensureConfig(cfgPath)
    if err != nil {
        fmt.Println("Config error:", err)
        return
    }

    // Port probing/fallback
    port := nextFreePort([]int{cfg.Port, 8081, 8082})
    if port == 0 {
        fmt.Println("No available port (8080/8081/8082). Close the other app and retry.")
        return
    }
    cfg.Port = port
    saveConfig(cfg, cfgPath)

    // Write runtime start time
    _ = os.WriteFile(filepath.Join(dataDir, "runtime", "start.txt"), []byte(time.Now().Format(time.RFC3339)), 0644)

    // Paths
    apacheDir := filepath.Join(exeDir, "bin", "apache")
    phpDir := filepath.Join(exeDir, "bin", "php")
    apacheConf := filepath.Join(apacheDir, "conf", "httpd.conf")
    docroot := filepath.Join(exeDir, "app", "public")

    if !fileExists(apacheConf) {
        fmt.Println("Apache not found. Please extract Apache to bin\\apache so conf/httpd.conf exists.")
        return
    }
    if !fileExists(filepath.Join(phpDir, "php-cgi.exe")) {
        fmt.Println("PHP not found. Please extract PHP NTS to bin\\php (must contain php-cgi.exe).")
        return
    }

    if err := patchApacheConf(apacheConf, docroot, phpDir, port); err != nil {
        fmt.Println("Failed to patch httpd.conf:", err)
        return
    }

    // Prepare backup scheduler script
    psPath := filepath.Join(exeDir, "launcher", "run_backup.ps1")
    _ = writeBackupScript(psPath, port)
    _ = scheduleBackupTask(psPath, cfg.AutoBackupTime)

    // Start Apache in foreground (developer console shows logs)
    httpd := filepath.Join(apacheDir, "bin", "httpd.exe")
    if !fileExists(httpd) {
        // some dists place httpd.exe at apache\\httpd.exe
        httpd = filepath.Join(apacheDir, "httpd.exe")
    }
    cmd := exec.Command(httpd, "-f", apacheConf, "-w")
    cmd.Stdout = os.Stdout
    cmd.Stderr = os.Stderr
    if err := cmd.Start(); err != nil {
        fmt.Println("Apache start failed:", err)
        return
    }

    // Open default browser
    time.Sleep(1200 * time.Millisecond)
    _ = exec.Command("rundll32", "url.dll,FileProtocolHandler", fmt.Sprintf("http://localhost:%d", port)).Start()

    _ = cmd.Wait()
}
