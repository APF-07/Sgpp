$ErrorActionPreference = 'Stop'
# Ejecutar en el equipo de XAMPP con la misma cuenta que inicia Apache.
$xampp = (Get-Item -LiteralPath $PSScriptRoot).Parent.Parent.Parent.FullName
$php = Join-Path $xampp 'php\php.exe'
$carpeta = Join-Path $xampp 'sgpp-privado'
$archivo = Join-Path $carpeta 'gmail.json'
if (-not (Test-Path -LiteralPath $php)) { throw 'No se encontro el PHP de XAMPP.' }
Write-Host 'SGPP | Correo institucional de los cuatro roles' -ForegroundColor Cyan
Write-Host 'Usa la cuenta autorizada para enviar avisos de la universidad.'
Write-Host 'Crea una clave de aplicacion para SGPP en https://myaccount.google.com/apppasswords'
Write-Host 'Nunca ingreses la clave habitual de Gmail. Usa solo la clave de aplicacion.'
$usuario = (Read-Host 'Correo remitente @undac.edu.pe').Trim().ToLowerInvariant()
if ($usuario -notmatch '^[a-z0-9._+-]+@undac\.edu\.pe$') { throw 'El correo debe pertenecer a la UNDAC.' }
$secreto = Read-Host 'Clave de aplicacion de 16 caracteres (entrada oculta)' -AsSecureString
try {
    $clave = ([System.Net.NetworkCredential]::new('', $secreto)).Password -replace '\s', ''
    if ($clave -notmatch '^[a-z0-9]{16}$') { throw 'Se requieren 16 caracteres de la clave de aplicacion.' }
    $json = @{ usuario=$usuario; clave=$clave } | ConvertTo-Json -Compress
    Write-Host 'Verificando el acceso a Gmail por TLS...'
    $json | & $php (Join-Path $PSScriptRoot 'enviar_correos.php') --validar
    if ($LASTEXITCODE -ne 0) { throw 'No se guardaron cambios.' }

    if (-not (Test-Path -LiteralPath $carpeta)) {
        New-Item -ItemType Directory -Path $carpeta | Out-Null
    }
    if ((Get-Item -LiteralPath $carpeta).Attributes -band [IO.FileAttributes]::ReparsePoint) {
        throw 'La carpeta privada no puede ser un enlace.'
    }
    $acl = [System.Security.AccessControl.DirectorySecurity]::new()
    $acl.SetAccessRuleProtection($true, $false)
    $cuenta = [System.Security.Principal.WindowsIdentity]::GetCurrent().User
    $sistema = [System.Security.Principal.SecurityIdentifier]::new('S-1-5-18')
    foreach ($sid in @($cuenta, $sistema)) {
        $regla = [System.Security.AccessControl.FileSystemAccessRule]::new($sid,'FullControl','ContainerInherit,ObjectInherit','None','Allow')
        $acl.AddAccessRule($regla)
    }
    Set-Acl -LiteralPath $carpeta -AclObject $acl
    if ((Test-Path -LiteralPath $archivo) -and ((Get-Item -LiteralPath $archivo).Attributes -band [IO.FileAttributes]::ReparsePoint)) {
        throw 'El archivo de configuracion no puede ser un enlace.'
    }
    [IO.File]::WriteAllText($archivo, $json, [Text.UTF8Encoding]::new($false))
    Write-Host 'Configuracion guardada fuera de htdocs. Actualiza la pagina de SGPP.' -ForegroundColor Green
} finally {
    $secreto.Dispose()
    $clave = $null
    $json = $null
}
