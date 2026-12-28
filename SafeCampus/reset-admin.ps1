$ErrorActionPreference = "Stop"
$php = "C:\xampp\php\php.exe"
$manager = Join-Path $PSScriptRoot "manage-admin.php"

if (-not (Test-Path -LiteralPath $php)) {
  throw "PHP CLI not found: $php"
}

Write-Host "Admin usernames in this XAMPP database:"
& $php $manager list
if ($LASTEXITCODE -ne 0) {
  throw "Could not read admin accounts from the database."
}

$username = Read-Host "Username to reset"
$securePassword = Read-Host "New password (at least 12 characters)" -AsSecureString
$confirmPassword = Read-Host "Confirm new password" -AsSecureString
$passwordPointer = [IntPtr]::Zero
$confirmPointer = [IntPtr]::Zero

try {
  $passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)
  $confirmPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($confirmPassword)
  $password = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)
  $confirmation = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($confirmPointer)

  if ($password -cne $confirmation) {
    throw "The passwords do not match."
  }
  if ($password.Length -lt 12 -or $password.Length -gt 200) {
    throw "The new password must be between 12 and 200 characters."
  }

  $env:SAFE_CAMPUS_RESET_PASSWORD = $password
  & $php $manager reset $username
  if ($LASTEXITCODE -ne 0) {
    throw "Password reset failed."
  }
}
finally {
  Remove-Item Env:SAFE_CAMPUS_RESET_PASSWORD -ErrorAction SilentlyContinue
  if ($passwordPointer -ne [IntPtr]::Zero) {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
  }
  if ($confirmPointer -ne [IntPtr]::Zero) {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($confirmPointer)
  }
  $password = $null
  $confirmation = $null
  $securePassword.Dispose()
  $confirmPassword.Dispose()
}
