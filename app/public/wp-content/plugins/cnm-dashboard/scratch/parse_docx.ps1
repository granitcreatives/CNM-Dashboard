Add-Type -AssemblyName System.IO.Compression.FileSystem

$files = Get-ChildItem -Path "C:\Users\Preoator" -Filter "*.docx" -Recurse -ErrorAction SilentlyContinue

foreach ($file in $files) {
    try {
        $zip = [System.IO.Compression.ZipFile]::OpenRead($file.FullName)
        $entry = $zip.Entries | Where-Object { $_.FullName -eq 'word/document.xml' }
        if ($entry) {
            $stream = $entry.Open()
            $reader = New-Object System.IO.StreamReader($stream)
            $xmlText = $reader.ReadToEnd()
            $stream.Close()
            $zip.Dispose()
            if ($xmlText -like "*Biology*") {
                Write-Output "FOUND Biology IN: $($file.FullName)"
            }
        }
    } catch {}
}
