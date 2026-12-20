#Requires -Version 7.5
<#
.SYNOPSIS
    Read-only probe of the Twilio SendGrid Email Logs API (Sentbook Stage 0).

.DESCRIPTION
    Sends a bounded set of read-only requests to POST /v3/logs and
    GET /v3/logs/{sg_message_id} and writes a sanitized JSON report that
    answers the open questions U1-U11 of the Sentbook technical specification.

    Safety properties:
      - The API key is read with a hidden prompt and kept in memory only.
        It is never written to disk, logs, the report or the console.
      - The report never contains API keys, email addresses, subjects,
        SMTP text, provider error messages or raw message/event IDs.
        IDs are replaced by HMAC pseudonyms with a per-run random salt.
      - The run stops on the first HTTP 429 by default and never sends
        load or burst traffic. A hard request cap applies to every run.
      - One run is one isolated context (label, region, API key, subuser
        scope) with its own report file. Nothing is shared between runs.
      - Reports cannot be written inside a Git working tree.

    See Appendix A and Appendix B of Sentbook-Technical-Specification.md.

.PARAMETER Label
    Short context label used for the report folder, e.g. "primary" or
    "eu-subuser". Lowercase letters, digits and hyphens only. Do not use
    names that identify an organization.

.PARAMETER Region
    "global" (https://api.sendgrid.com) or "eu" (https://api.eu.sendgrid.com,
    EU regional subusers only).

.PARAMETER SubuserId
    Numeric subuser ID. When set, every list call sends "subusers": [id] and
    every detail call sends ?subuser=id (parent key acting for a subuser).

.PARAMETER Days
    Number of consecutive 24-hour windows scanned for density and retention.

.PARAMETER IncludeParentComparison
    With -SubuserId: compares results with and without the subuser context.

.PARAMETER IncludeScopeNegative
    Prompts for a second key WITHOUT Email Activity access and checks that
    the list call is rejected.

.PARAMETER IncludeControlledMessage
    Interactive test: you send one email with a generated unique subject to a
    mailbox you control; the probe finds exactly that message and follows it.

.PARAMETER On429
    "Stop" (default): stop the run at the first HTTP 429.
    "PauseOnce": wait once (Retry-After if valid, otherwise 300 s), retry the
    same request once, and stop if it is rate limited again.

.PARAMETER MinRemaining
    Stop before the next request when X-RateLimit-Remaining drops below this
    value. X-RateLimit-Reset is never interpreted.

.PARAMETER MaxRequests
    Hard cap on requests in this run.

.PARAMETER OutputDirectory
    Folder for reports. Must be outside any Git working tree.

.PARAMETER ShowErrorsInConsole
    Print provider error messages (truncated, email-like strings redacted) to
    the console only. They are never written to the report.

.EXAMPLE
    pwsh -NoProfile -File .\tools\sendgrid-api-probe.ps1 -Label primary

.EXAMPLE
    pwsh -NoProfile -File .\tools\sendgrid-api-probe.ps1 -Label sub1 -SubuserId 1234567 -IncludeParentComparison

.EXAMPLE
    pwsh -NoProfile -File .\tools\sendgrid-api-probe.ps1 -Label eu1 -Region eu -Days 3
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory)]
    [ValidatePattern('^[a-z0-9][a-z0-9-]{0,39}$')]
    [string]$Label,

    [ValidateSet('global', 'eu')]
    [string]$Region = 'global',

    [ValidatePattern('^\d{1,20}$')]
    [string]$SubuserId,

    [ValidateRange(1, 40)]
    [int]$Days = 35,

    [switch]$IncludeParentComparison,
    [switch]$IncludeScopeNegative,
    [switch]$IncludeControlledMessage,

    [ValidateRange(5, 60)]
    [int]$ControlledMessageMinutes = 30,

    [ValidateSet('Stop', 'PauseOnce')]
    [string]$On429 = 'Stop',

    [ValidateRange(0, 1000)]
    [int]$MinRemaining = 25,

    [ValidateRange(10, 1000)]
    [int]$MaxRequests = 300,

    [string]$OutputDirectory = (Join-Path ([Environment]::GetFolderPath('LocalApplicationData')) 'sentbook-probe'),

    [switch]$ShowErrorsInConsole
)

$ErrorActionPreference = 'Stop'

# --------------------------------------------------------------------------
# Run state (one isolated context per process)
# --------------------------------------------------------------------------

$script:ListRequiredFields   = @('from_email', 'sg_message_id', 'subject', 'to_email', 'status', 'sg_message_id_created_at')
$script:ListOptionalFields   = @('reason')
$script:DetailRequiredFields = @('api_key_id', 'events', 'from_email', 'sg_message_id', 'client_ip', 'status', 'subject', 'to_email')
$script:KnownStatuses        = @('processed', 'delivered', 'deferred', 'dropped', 'bounced', 'blocked')
$script:FinalStatuses        = @('delivered', 'bounced', 'blocked', 'dropped')
$script:Inv                  = [System.Globalization.CultureInfo]::InvariantCulture
$script:Salt                 = [System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32)
$script:BaseUrl              = if ($Region -eq 'eu') { 'https://api.eu.sendgrid.com' } else { 'https://api.sendgrid.com' }
$script:Key                  = $null
$script:RequestLog           = [System.Collections.Generic.List[object]]::new()
$script:Results              = [ordered]@{}
$script:DayWindows           = [System.Collections.Generic.List[object]]::new()
$script:PartitionWindow      = $null
$script:HaltReason           = $null
$script:PendingHalt          = $null
$script:Paused429            = $false
$script:RequestCount         = 0
$script:RunId                = [guid]::NewGuid().ToString()
$script:StartedAt            = [datetimeoffset]::UtcNow

# --------------------------------------------------------------------------
# Generic helpers
# --------------------------------------------------------------------------

function Stop-Probe([string]$Reason) {
    $script:HaltReason = $Reason
    throw "probe-halt: $Reason"
}

function Get-Prop($Object, [string]$Name) {
    if ($null -eq $Object -or -not ($Object -is [System.Management.Automation.PSCustomObject])) { return $null }
    $p = $Object.PSObject.Properties[$Name]
    if ($p) { return $p.Value }
    return $null
}

function Get-Pseudonym([string]$Value) {
    if ([string]::IsNullOrEmpty($Value)) { return $null }
    $mac = [System.Security.Cryptography.HMACSHA256]::HashData($script:Salt, [System.Text.Encoding]::UTF8.GetBytes($Value))
    return ([Convert]::ToHexString($mac)).Substring(0, 12).ToLowerInvariant()
}

function Get-SafeName($Value) {
    if ($Value -is [string] -and $Value -match '^[A-Za-z0-9_.\-]{1,40}$') { return $Value }
    if ($null -eq $Value) { return '<missing>' }
    return '<non-standard>'
}

function Get-SafeHeaderValue([string]$Value) {
    if ($null -eq $Value) { return $null }
    if ($Value -match '^[A-Za-z0-9 ,:+\-]{1,64}$') { return $Value }
    return '<unexpected-format>'
}

function Get-TimeShape([string]$Value) {
    if ($null -eq $Value) { return $null }
    return ($Value -replace '[0-9]', 'd')
}

function Get-IdShape([string]$Value) {
    if ($null -eq $Value) { return $null }
    return (($Value -replace '[A-Za-z]', 'a') -replace '[0-9]', '9')
}

function Format-Time([datetimeoffset]$Time) {
    return $Time.UtcDateTime.ToString("yyyy-MM-dd'T'HH:mm:ss'Z'", $script:Inv)
}

function Get-UtcSeconds([double]$OffsetMinutes = 0) {
    return [datetimeoffset]::FromUnixTimeSeconds([datetimeoffset]::UtcNow.AddMinutes($OffsetMinutes).ToUnixTimeSeconds())
}

function ConvertTo-TimeOrNull($Value) {
    if ($Value -is [datetimeoffset]) { return $Value }
    if (-not ($Value -is [string]) -or [string]::IsNullOrWhiteSpace($Value)) { return $null }
    $d = [datetimeoffset]::MinValue
    if ([datetimeoffset]::TryParse($Value, $script:Inv, [System.Globalization.DateTimeStyles]::AssumeUniversal, [ref]$d)) { return $d }
    return $null
}

function Get-HeaderValue($Headers, [string]$Name) {
    if ($null -eq $Headers) { return $null }
    foreach ($k in $Headers.Keys) {
        if ($k -ieq $Name) { return (@($Headers[$k]) -join ',') }
    }
    return $null
}

function Get-OrderOf($Values) {
    $t = @($Values)
    if ($t.Count -lt 3) { return 'insufficient-data' }
    $asc = $true; $desc = $true
    for ($i = 1; $i -lt $t.Count; $i++) {
        if ($t[$i] -lt $t[$i - 1]) { $asc = $false }
        if ($t[$i] -gt $t[$i - 1]) { $desc = $false }
    }
    if ($asc -and $desc) { return 'all-equal' }
    if ($asc) { return 'ascending' }
    if ($desc) { return 'descending' }
    return 'unordered'
}

function Get-IdSet($Messages) {
    $set = [System.Collections.Generic.HashSet[string]]::new([System.StringComparer]::Ordinal)
    foreach ($m in @($Messages)) { if ($m -and $m.Id) { [void]$set.Add($m.Id) } }
    return , $set
}

function Add-Count($Dictionary, [string]$Key) {
    if (-not $Dictionary.Contains($Key)) { $Dictionary[$Key] = 0 }
    $Dictionary[$Key]++
}

function Test-Ok($Result) {
    return ($null -ne $Result -and $Result.Outcome -in 'ok', 'ok_empty')
}

function Get-RetryAfterSeconds([string]$Value) {
    if ([string]::IsNullOrWhiteSpace($Value)) { return $null }
    $s = 0
    if ([int]::TryParse($Value.Trim(), [ref]$s)) {
        if ($s -ge 1 -and $s -le 900) { return $s }
        return $null
    }
    $d = [datetimeoffset]::MinValue
    if ([datetimeoffset]::TryParse($Value, $script:Inv, [System.Globalization.DateTimeStyles]::AssumeUniversal, [ref]$d)) {
        $delta = [int][math]::Ceiling(($d - [datetimeoffset]::UtcNow).TotalSeconds)
        if ($delta -ge 1 -and $delta -le 900) { return $delta }
    }
    return $null
}

function Get-RepositoryRoot([string]$Start) {
    if ([string]::IsNullOrWhiteSpace($Start)) { return $null }
    $dir = [System.IO.DirectoryInfo]::new([System.IO.Path]::GetFullPath($Start))
    while ($null -ne $dir) {
        if (Test-Path -LiteralPath (Join-Path $dir.FullName '.git')) { return $dir.FullName }
        $dir = $dir.Parent
    }
    return $null
}

function Assert-OutsideRepository([string]$Path) {
    $sep = [System.IO.Path]::DirectorySeparatorChar
    $full = [System.IO.Path]::GetFullPath($Path).TrimEnd('\', '/') + $sep
    foreach ($start in @($PSScriptRoot, (Get-Location).Path, $Path)) {
        $root = Get-RepositoryRoot $start
        if ($root) {
            $rootFull = [System.IO.Path]::GetFullPath($root).TrimEnd('\', '/') + $sep
            if ($full.StartsWith($rootFull, [System.StringComparison]::OrdinalIgnoreCase)) {
                throw "Refusing to write reports inside a Git working tree. Choose -OutputDirectory outside it."
            }
        }
    }
    return $full.TrimEnd('\', '/')
}

function Get-SafeErrorInfo($Json) {
    $fields = [System.Collections.Generic.List[string]]::new()
    $fingerprints = [System.Collections.Generic.List[string]]::new()
    $lengths = [System.Collections.Generic.List[int]]::new()
    $count = 0
    foreach ($e in @(Get-Prop $Json 'errors')) {
        if ($null -eq $e) { continue }
        $count++
        $f = Get-Prop $e 'field'
        if ($f -is [string] -and $f) { $fields.Add($(if ($f -match '^[A-Za-z0-9_.\[\]\-]{1,64}$') { $f } else { '<redacted>' })) }
        $m = Get-Prop $e 'message'
        if ($m -is [string] -and $m) {
            $fingerprints.Add((Get-Pseudonym $m))
            $lengths.Add($m.Length)
            if ($ShowErrorsInConsole) {
                $safe = $m -replace '[^\s"''<>()]+@[^\s"''<>()]+', '<email>'
                if ($safe.Length -gt 200) { $safe = $safe.Substring(0, 200) + '...' }
                Write-Host "    provider error (console only, not saved): $safe" -ForegroundColor DarkYellow
            }
        }
    }
    return [ordered]@{
        count               = $count
        fields              = @($fields | Sort-Object -Unique)
        messageFingerprints = @($fingerprints)
        messageLengths      = @($lengths)
        note                = 'Provider error messages are never stored; fingerprints allow equality checks within this run only.'
    }
}

# --------------------------------------------------------------------------
# HTTP layer
# --------------------------------------------------------------------------

function Invoke-ProbeOnce {
    param(
        [string]$Method,
        [string]$Path,
        [hashtable]$Body,
        [string]$Class,
        [securestring]$Key
    )
    $script:RequestCount++
    $headers = @{
        Authorization = 'Bearer ' + (ConvertFrom-SecureString -SecureString $Key -AsPlainText)
        Accept        = 'application/json'
    }
    $request = @{
        Method             = $Method
        Uri                = $script:BaseUrl + $Path
        Headers            = $headers
        SkipHttpErrorCheck = $true
        TimeoutSec         = 60
        MaximumRedirection = 0
    }
    if ($Body) {
        $request.Body        = $Body | ConvertTo-Json -Compress -Depth 6
        $request.ContentType = 'application/json'
    }

    $sw = [System.Diagnostics.Stopwatch]::StartNew()
    $resp = $null
    $transportError = $null
    try {
        $resp = Invoke-WebRequest @request
    }
    catch {
        $transportError = $_.Exception.GetType().Name
    }
    finally {
        $sw.Stop()
        $headers.Clear()
        $request.Clear()
    }

    $entry = [ordered]@{
        seq         = $script:RequestCount
        at          = [datetimeoffset]::UtcNow.ToString('o')
        class       = $Class
        httpStatus  = $null
        outcome     = $null
        ms          = $sw.ElapsedMilliseconds
        bytes       = $null
        contentType = $null
        rlLimit     = $null
        rlRemaining = $null
        rlReset     = $null
        retryAfter  = $null
        date        = $null
    }

    if ($transportError) {
        $entry.outcome = 'transport_error'
        $entry['errorType'] = $transportError
        $script:RequestLog.Add($entry)
        return [pscustomobject]@{ Outcome = 'transport_error'; HttpStatus = $null; Json = $null; Meta = $entry; ErrorInfo = $null }
    }

    $entry.httpStatus  = [int]$resp.StatusCode
    $entry.bytes       = $resp.RawContentLength
    $entry.contentType = Get-SafeHeaderValue ((Get-HeaderValue $resp.Headers 'Content-Type') -replace '[;=/]', ' ')
    $entry.rlLimit     = Get-SafeHeaderValue (Get-HeaderValue $resp.Headers 'X-RateLimit-Limit')
    $entry.rlRemaining = Get-SafeHeaderValue (Get-HeaderValue $resp.Headers 'X-RateLimit-Remaining')
    $entry.rlReset     = Get-SafeHeaderValue (Get-HeaderValue $resp.Headers 'X-RateLimit-Reset')
    $entry.retryAfter  = Get-SafeHeaderValue (Get-HeaderValue $resp.Headers 'Retry-After')
    $entry.date        = Get-SafeHeaderValue (Get-HeaderValue $resp.Headers 'Date')

    $text = $resp.Content
    if ($text -is [byte[]]) { $text = [System.Text.Encoding]::UTF8.GetString($text) }
    $json = $null
    $parsed = $false
    if (-not [string]::IsNullOrWhiteSpace([string]$text)) {
        try {
            $json = ([string]$text) | ConvertFrom-Json -Depth 64 -DateKind String
            $parsed = $true
        }
        catch {
            $parsed = $false
        }
    }
    $text = $null

    $outcome = if ($entry.httpStatus -eq 429) { 'rate_limited' }
    elseif ($entry.httpStatus -lt 200 -or $entry.httpStatus -ge 300) { 'http_error' }
    elseif (-not $parsed) { 'invalid_json' }
    else { 'parsed' }

    $errorInfo = $null
    if ($outcome -in 'http_error', 'rate_limited' -and $parsed) { $errorInfo = Get-SafeErrorInfo $json }

    $entry.outcome = $outcome
    $script:RequestLog.Add($entry)
    return [pscustomobject]@{ Outcome = $outcome; HttpStatus = $entry.httpStatus; Json = $json; Meta = $entry; ErrorInfo = $errorInfo }
}

function Invoke-Probe {
    param(
        [Parameter(Mandatory)][ValidateSet('GET', 'POST')][string]$Method,
        [Parameter(Mandatory)][string]$Path,
        [hashtable]$Body,
        [Parameter(Mandatory)][string]$Class,
        [securestring]$Key = $script:Key
    )
    if (-not $Key) { throw 'No API key in memory.' }
    if ($script:PendingHalt) { Stop-Probe $script:PendingHalt }
    if ($script:RequestCount -ge $MaxRequests) { Stop-Probe 'request-cap-reached' }

    $r = Invoke-ProbeOnce -Method $Method -Path $Path -Body $Body -Class $Class -Key $Key
    if ($r.Outcome -eq 'rate_limited') {
        if ($On429 -eq 'PauseOnce' -and -not $script:Paused429) {
            $script:Paused429 = $true
            $wait = Get-RetryAfterSeconds $r.Meta.retryAfter
            if (-not $wait) { $wait = 300 }
            Write-Host "HTTP 429 received. Pausing $wait s once (On429=PauseOnce), then retrying this request once." -ForegroundColor Yellow
            Start-Sleep -Seconds $wait
            if ($script:RequestCount -ge $MaxRequests) { Stop-Probe 'request-cap-reached' }
            $r = Invoke-ProbeOnce -Method $Method -Path $Path -Body $Body -Class $Class -Key $Key
        }
        if ($r.Outcome -eq 'rate_limited') { Stop-Probe 'http-429' }
    }

    # Headroom check: uses X-RateLimit-Remaining only; X-RateLimit-Reset is never interpreted.
    $remaining = 0
    $rawRemaining = [string]$r.Meta.rlRemaining
    if ($rawRemaining -and [int]::TryParse(($rawRemaining.Split(',')[0]).Trim(), [ref]$remaining) -and $remaining -lt $MinRemaining) {
        $script:PendingHalt = 'rate-limit-headroom-low'
    }
    return $r
}

# --------------------------------------------------------------------------
# Endpoint wrappers with structure validation
# --------------------------------------------------------------------------

function Get-WindowQuery([datetimeoffset]$From, [datetimeoffset]$To) {
    return ('sg_message_id_created_at >= TIMESTAMP "{0}" AND sg_message_id_created_at < TIMESTAMP "{1}"' -f (Format-Time $From), (Format-Time $To))
}

function ConvertTo-ListResult($Response, [datetimeoffset]$From, [datetimeoffset]$To, [int]$Limit) {
    $res = [ordered]@{
        Outcome      = $Response.Outcome
        HttpStatus   = $Response.HttpStatus
        ErrorInfo    = $Response.ErrorInfo
        Meta         = $Response.Meta
        RawCount     = 0
        Messages     = @()
        InvalidItems = 0
        OutOfWindow  = 0
        Saturated    = $false
        Missing      = [ordered]@{}
        Nulls        = [ordered]@{}
        ExtraFields  = @()
        Statuses     = [ordered]@{}
    }
    if ($Response.Outcome -ne 'parsed') { return [pscustomobject]$res }

    $prop = $null
    if ($Response.Json -is [System.Management.Automation.PSCustomObject]) { $prop = $Response.Json.PSObject.Properties['messages'] }
    if ($null -eq $prop -or -not ($prop.Value -is [array])) {
        $res.Outcome = 'invalid_structure'
        $Response.Meta.outcome = 'invalid_structure'
        return [pscustomobject]$res
    }

    $items = $prop.Value
    $res.RawCount = $items.Count
    $res.Saturated = ($items.Count -ge $Limit)
    $extra = [System.Collections.Generic.HashSet[string]]::new()
    $valid = [System.Collections.Generic.List[object]]::new()
    $known = $script:ListRequiredFields + $script:ListOptionalFields

    foreach ($it in $items) {
        if (-not ($it -is [System.Management.Automation.PSCustomObject])) { $res.InvalidItems++; continue }
        foreach ($f in $known) {
            $p = $it.PSObject.Properties[$f]
            if ($null -eq $p) {
                if ($f -in $script:ListRequiredFields) { Add-Count $res.Missing $f }
            }
            elseif ($null -eq $p.Value) {
                Add-Count $res.Nulls $f
            }
        }
        foreach ($n in $it.PSObject.Properties.Name) {
            if ($n -notin $known) { [void]$extra.Add((Get-SafeName $n)) }
        }
        $id = Get-Prop $it 'sg_message_id'
        $createdRaw = Get-Prop $it 'sg_message_id_created_at'
        $created = ConvertTo-TimeOrNull $createdRaw
        if (-not ($id -is [string]) -or [string]::IsNullOrEmpty($id) -or $null -eq $created) { $res.InvalidItems++; continue }
        if ($created -lt $From -or $created -ge $To) { $res.OutOfWindow++ }
        $status = Get-Prop $it 'status'
        $statusKey = Get-SafeName $status
        Add-Count $res.Statuses $statusKey
        $valid.Add([pscustomobject]@{
            Id         = $id
            Created    = $created
            CreatedRaw = [string]$createdRaw
            Status     = $statusKey
            Subject    = Get-Prop $it 'subject'
        })
    }

    $res.Messages = $valid.ToArray()
    $res.ExtraFields = @($extra | Sort-Object)
    if ($res.InvalidItems -gt 0) { $res.Outcome = 'invalid_items' }
    elseif ($items.Count -eq 0) { $res.Outcome = 'ok_empty' }
    else { $res.Outcome = 'ok' }
    $Response.Meta.outcome = $res.Outcome
    return [pscustomobject]$res
}

function Invoke-List {
    param(
        [Parameter(Mandatory)][datetimeoffset]$From,
        [Parameter(Mandatory)][datetimeoffset]$To,
        [int]$Limit = 1000,
        [string]$Extra,
        [string]$QueryOverride,
        [ValidateSet('session', 'parent')][string]$Scope = 'session',
        [string]$Class = 'list',
        [securestring]$Key = $script:Key
    )
    $query = if ($QueryOverride) { $QueryOverride } else { Get-WindowQuery $From $To }
    if ($Extra) { $query = "$query AND $Extra" }
    $body = @{ query = $query; limit = $Limit }
    if ($Scope -eq 'session' -and $SubuserId) { $body.subusers = @($SubuserId) }
    $r = Invoke-Probe -Method POST -Path '/v3/logs' -Body $body -Class $Class -Key $Key
    return ConvertTo-ListResult $r $From $To $Limit
}

function ConvertTo-DetailResult($Response, [string]$RequestedId) {
    $res = [ordered]@{
        Outcome     = $Response.Outcome
        HttpStatus  = $Response.HttpStatus
        ErrorInfo   = $Response.ErrorInfo
        Meta        = $Response.Meta
        Json        = $null
        Events      = @()
        MissingTop  = @()
        NullTop     = @()
        ExtraTop    = @()
        EventIssues = [ordered]@{}
        IdMatches   = $false
    }
    if ($Response.Outcome -ne 'parsed') { return [pscustomobject]$res }
    if (-not ($Response.Json -is [System.Management.Automation.PSCustomObject])) {
        $res.Outcome = 'invalid_structure'; $Response.Meta.outcome = $res.Outcome
        return [pscustomobject]$res
    }
    $json = $Response.Json
    $res.Json = $json
    foreach ($f in $script:DetailRequiredFields) {
        $p = $json.PSObject.Properties[$f]
        if ($null -eq $p) { $res.MissingTop += $f }
        elseif ($null -eq $p.Value) { $res.NullTop += $f }
    }
    $res.ExtraTop = @($json.PSObject.Properties.Name | Where-Object { $_ -notin $script:DetailRequiredFields } | ForEach-Object { Get-SafeName $_ } | Sort-Object -Unique)

    $ev = $json.PSObject.Properties['events']
    if ($null -eq $ev -or -not ($ev.Value -is [array])) {
        $res.Outcome = 'invalid_structure'; $Response.Meta.outcome = $res.Outcome
        return [pscustomobject]$res
    }
    $events = @($ev.Value)
    $issues = [ordered]@{ nonObject = 0; missingEventType = 0; missingTimestamp = 0; nonNumericTimestamp = 0; missingEventId = 0 }
    foreach ($e in $events) {
        if (-not ($e -is [System.Management.Automation.PSCustomObject])) { $issues.nonObject++; continue }
        if (-not (Get-Prop $e 'event')) { $issues.missingEventType++ }
        $ts = Get-Prop $e 'timestamp'
        if ($null -eq $ts) { $issues.missingTimestamp++ }
        else {
            $n = 0L
            if (-not [long]::TryParse([string]$ts, [ref]$n)) { $issues.nonNumericTimestamp++ }
        }
        if (-not (Get-Prop $e 'sg_event_id')) { $issues.missingEventId++ }
    }
    $res.Events = $events
    $res.EventIssues = $issues
    $sgId = Get-Prop $json 'sg_message_id'
    $res.IdMatches = ($sgId -is [string] -and $sgId -ceq $RequestedId)

    $res.Outcome = if (-not $res.IdMatches -or $issues.nonObject -gt 0) { 'invalid_structure' }
    elseif ($events.Count -eq 0) { 'ok_empty' }
    else { 'ok' }
    $Response.Meta.outcome = $res.Outcome
    return [pscustomobject]$res
}

function Invoke-Detail {
    param(
        [Parameter(Mandatory)][string]$MessageId,
        [ValidateSet('session', 'parent')][string]$Scope = 'session',
        [string]$Class = 'detail'
    )
    $path = '/v3/logs/' + [uri]::EscapeDataString($MessageId)
    if ($Scope -eq 'session' -and $SubuserId) { $path += '?subuser=' + [uri]::EscapeDataString($SubuserId) }
    $r = Invoke-Probe -Method GET -Path $path -Class $Class
    return ConvertTo-DetailResult $r $MessageId
}

function Get-ListSummary($List) {
    return [ordered]@{
        outcome         = $List.Outcome
        httpStatus      = $List.HttpStatus
        rawCount        = $List.RawCount
        saturated       = $List.Saturated
        invalidItems    = $List.InvalidItems
        outOfWindow     = $List.OutOfWindow
        missingRequired = $List.Missing
        nullFields      = $List.Nulls
        extraFields     = $List.ExtraFields
        error           = $List.ErrorInfo
        ms              = $List.Meta.ms
        bytes           = $List.Meta.bytes
    }
}

function Get-DetailSummary($Detail, [string]$ListStatus) {
    $types = [ordered]@{}
    $fieldsByType = [ordered]@{}
    $tsShapes = [System.Collections.Generic.HashSet[string]]::new()
    $stamps = [System.Collections.Generic.List[long]]::new()
    $eventIds = [System.Collections.Generic.HashSet[string]]::new([System.StringComparer]::Ordinal)
    foreach ($e in @($Detail.Events)) {
        if (-not ($e -is [System.Management.Automation.PSCustomObject])) { continue }
        $type = Get-SafeName (Get-Prop $e 'event')
        if (-not $types.Contains($type)) {
            $types[$type] = 0
            $fieldsByType[$type] = [System.Collections.Generic.HashSet[string]]::new()
        }
        $types[$type]++
        foreach ($n in $e.PSObject.Properties.Name) { [void]$fieldsByType[$type].Add((Get-SafeName $n)) }
        $ts = Get-Prop $e 'timestamp'
        if ($null -ne $ts) { [void]$tsShapes.Add((Get-TimeShape ([string]$ts))) }
        $num = 0L
        if ([long]::TryParse([string]$ts, [ref]$num)) { $stamps.Add($num) }
        $eid = Get-Prop $e 'sg_event_id'
        if ($eid -is [string] -and $eid) { [void]$eventIds.Add((Get-Pseudonym $eid)) }
    }
    $fields = [ordered]@{}
    foreach ($k in $fieldsByType.Keys) { $fields[$k] = @($fieldsByType[$k] | Sort-Object) }
    return [ordered]@{
        outcome          = $Detail.Outcome
        httpStatus       = $Detail.HttpStatus
        error            = $Detail.ErrorInfo
        idMatches        = $Detail.IdMatches
        missingTopLevel  = $Detail.MissingTop
        nullTopLevel     = $Detail.NullTop
        extraTopLevel    = $Detail.ExtraTop
        listStatus       = $ListStatus
        detailStatus     = Get-SafeName (Get-Prop $Detail.Json 'status')
        eventCount       = @($Detail.Events).Count
        eventTypes       = $types
        fieldsByType     = $fields
        eventIssues      = $Detail.EventIssues
        timestampShapes  = @($tsShapes | Sort-Object)
        eventOrder       = Get-OrderOf $stamps
        eventIdSet       = @($eventIds | Sort-Object)
        ms               = $Detail.Meta.ms
        bytes            = $Detail.Meta.bytes
    }
}

function Get-AllDayMessages {
    $all = [System.Collections.Generic.List[object]]::new()
    foreach ($w in $script:DayWindows) {
        if (Test-Ok $w.Result) { foreach ($m in $w.Result.Messages) { $all.Add($m) } }
    }
    return , $all.ToArray()
}

# --------------------------------------------------------------------------
# Tests
# --------------------------------------------------------------------------

function Invoke-T01 {
    Write-Host '[T01] list authorization'
    $to = Get-UtcSeconds
    $l = Invoke-List -From $to.AddHours(-1) -To $to -Limit 1
    $script:Results['T01_auth_list'] = [ordered]@{
        verdict = if (Test-Ok $l) { 'pass' } else { 'fail' }
        list    = Get-ListSummary $l
    }
    return (Test-Ok $l)
}

function Invoke-T03 {
    Write-Host '[T03] limit validation'
    $to = Get-UtcSeconds -OffsetMinutes -5
    $from = $to.AddDays(-1)
    $out = [ordered]@{}
    foreach ($limit in 0, 1, 10, 1000, 1001) {
        $l = Invoke-List -From $from -To $to -Limit $limit
        $out["limit_$limit"] = [ordered]@{
            documentedValid     = ($limit -ge 1 -and $limit -le 1000)
            accepted            = (Test-Ok $l)
            rawCountWithinLimit = ($l.RawCount -le [math]::Max($limit, 0))
            list                = Get-ListSummary $l
        }
    }
    $script:Results['T03_limits'] = $out
}

function Invoke-T04 {
    Write-Host '[T04] timestamp literal formats'
    $end = Get-UtcSeconds -OffsetMinutes -5
    $start = $end.AddHours(-1)
    $s = $start.UtcDateTime
    $e = $end.UtcDateTime
    $variants = [ordered]@{
        seconds_z  = 'yyyy-MM-dd''T''HH:mm:ss''Z'''
        millis_z   = 'yyyy-MM-dd''T''HH:mm:ss.fff''Z'''
        micros_z   = 'yyyy-MM-dd''T''HH:mm:ss.ffffff''Z'''
        offset_utc = 'yyyy-MM-dd''T''HH:mm:ss''+00:00'''
        no_zone    = 'yyyy-MM-dd''T''HH:mm:ss'
        space_sep  = 'yyyy-MM-dd HH:mm:ss'
    }
    $out = [ordered]@{}
    $acceptedCounts = [System.Collections.Generic.HashSet[int]]::new()
    foreach ($name in $variants.Keys) {
        $fmt = $variants[$name]
        $q = 'sg_message_id_created_at >= TIMESTAMP "{0}" AND sg_message_id_created_at < TIMESTAMP "{1}"' -f $s.ToString($fmt, $script:Inv), $e.ToString($fmt, $script:Inv)
        $l = Invoke-List -From $start -To $end -Limit 1000 -QueryOverride $q
        if (Test-Ok $l) { [void]$acceptedCounts.Add($l.RawCount) }
        $out[$name] = [ordered]@{ accepted = (Test-Ok $l); list = Get-ListSummary $l }
    }
    $out['acceptedFormatsReturnSameCount'] = if ($acceptedCounts.Count -eq 0) { $null } else { ($acceptedCounts.Count -eq 1) }
    $script:Results['T04_timestamp_formats'] = $out
}

function Invoke-T05 {
    Write-Host "[T05] density and retention over $Days day(s)"
    $anchor = Get-UtcSeconds -OffsetMinutes -5
    $rows = [System.Collections.Generic.List[object]]::new()
    $statusHistogram = [ordered]@{}
    $fieldMissing = [ordered]@{}
    $fieldNulls = [ordered]@{}
    $extraFields = [System.Collections.Generic.HashSet[string]]::new()
    $timeShapes = [System.Collections.Generic.HashSet[string]]::new()
    $idShapes = [System.Collections.Generic.HashSet[string]]::new()
    $idLengths = [System.Collections.Generic.HashSet[int]]::new()

    for ($d = 0; $d -lt $Days; $d++) {
        $to = $anchor.AddDays(-$d)
        $from = $to.AddDays(-1)
        $l = Invoke-List -From $from -To $to -Limit 1000
        $script:DayWindows.Add([pscustomobject]@{ DaysAgo = $d; From = $from; To = $to; Result = $l })

        foreach ($k in $l.Missing.Keys) { for ($i = 0; $i -lt $l.Missing[$k]; $i++) { Add-Count $fieldMissing $k } }
        foreach ($k in $l.Nulls.Keys) { for ($i = 0; $i -lt $l.Nulls[$k]; $i++) { Add-Count $fieldNulls $k } }
        foreach ($x in $l.ExtraFields) { [void]$extraFields.Add($x) }
        foreach ($k in $l.Statuses.Keys) { if (-not $statusHistogram.Contains($k)) { $statusHistogram[$k] = 0 }; $statusHistogram[$k] += $l.Statuses[$k] }
        foreach ($m in $l.Messages) {
            [void]$timeShapes.Add((Get-TimeShape $m.CreatedRaw))
            [void]$idShapes.Add((Get-IdShape $m.Id))
            [void]$idLengths.Add($m.Id.Length)
        }
        $sorted = @($l.Messages | ForEach-Object { $_.Created } | Sort-Object)
        $rows.Add([ordered]@{
            daysAgo      = $d
            outcome      = $l.Outcome
            httpStatus   = $l.HttpStatus
            rawCount     = $l.RawCount
            saturated    = $l.Saturated
            invalidItems = $l.InvalidItems
            outOfWindow  = $l.OutOfWindow
            minCreated   = if ($sorted.Count) { Format-Time $sorted[0] } else { $null }
            maxCreated   = if ($sorted.Count) { Format-Time $sorted[-1] } else { $null }
            ms           = $l.Meta.ms
            bytes        = $l.Meta.bytes
        })
    }

    $okRows = @($rows | Where-Object { $_.outcome -in 'ok', 'ok_empty' })
    $oldest = $null
    foreach ($r in $okRows) {
        if ($r.minCreated) {
            $t = ConvertTo-TimeOrNull $r.minCreated
            if ($null -eq $oldest -or $t -lt $oldest) { $oldest = $t }
        }
    }
    $unknown = @($statusHistogram.Keys | Where-Object { $_ -notin $script:KnownStatuses })

    $script:Results['T05_density'] = [ordered]@{
        verdict                   = if ($okRows.Count -eq $rows.Count) { 'complete' } else { 'partial' }
        failedDays                = @($rows | Where-Object { $_.outcome -notin 'ok', 'ok_empty' } | ForEach-Object { $_.daysAgo })
        anchor                    = Format-Time $anchor
        days                      = $rows
        statusHistogram           = $statusHistogram
        unknownStatuses           = $unknown
        missingRequiredFields     = $fieldMissing
        nullFields                = $fieldNulls
        extraListFields           = @($extraFields | Sort-Object)
        createdAtShapes           = @($timeShapes | Sort-Object)
        messageIdShapes           = @($idShapes | Sort-Object | Select-Object -First 10)
        messageIdLengths          = @($idLengths | Sort-Object)
        oldestObservedCreatedAt   = if ($oldest) { Format-Time $oldest } else { $null }
        oldestObservedAgeDays     = if ($oldest) { [math]::Round(($anchor - $oldest).TotalDays, 3) } else { $null }
        daysBeyond30WithData      = @($okRows | Where-Object { $_.daysAgo -ge 30 -and $_.rawCount -gt 0 } | ForEach-Object { $_.daysAgo })
        note                      = 'Only valid responses count. The oldest observed message is a lower bound for retention only if mail was sent at that time.'
    }

    $orders = @()
    foreach ($w in $script:DayWindows) {
        if ((Test-Ok $w.Result) -and $w.Result.Messages.Count -ge 3) { $orders += (Get-OrderOf @($w.Result.Messages | ForEach-Object { $_.Created })) }
    }
    $script:Results['T06_order'] = [ordered]@{
        perResponse = $orders
        summary     = @($orders | Sort-Object -Unique)
    }
}

function Invoke-T07 {
    Write-Host '[T07] saturation behavior'
    $candidates = @($script:DayWindows | Where-Object { (Test-Ok $_.Result) -and $_.Result.Saturated } | Sort-Object { $_.DaysAgo })
    if (-not $candidates.Count) {
        $script:Results['T07_saturation'] = [ordered]@{ verdict = 'not_observed'; note = 'No valid 24 h window with >= 1000 records.' }
        return
    }
    $w = $candidates[0]
    $from = $w.From
    $to = $w.To
    $mid0 = $from.AddSeconds([math]::Floor(($to - $from).TotalSeconds / 2))
    $times = @($w.Result.Messages | ForEach-Object { $_.Created })
    $laterShare = if ($times.Count) { [math]::Round(@($times | Where-Object { $_ -ge $mid0 }).Count / $times.Count, 3) } else { $null }

    $steps = [System.Collections.Generic.List[object]]::new()
    $budget = 24
    $smallest = ($to - $from).TotalSeconds
    $verdict = 'observed'
    while ($budget -gt 0 -and ($to - $from).TotalSeconds -gt 1) {
        $mid = $from.AddSeconds([math]::Floor(($to - $from).TotalSeconds / 2))
        $a = Invoke-List -From $from -To $mid; $budget--
        if (-not (Test-Ok $a)) { $verdict = 'inconclusive'; $steps.Add([ordered]@{ seconds = ($mid - $from).TotalSeconds; half = 'first'; list = Get-ListSummary $a }); break }
        if ($a.Saturated) {
            $to = $mid; $smallest = ($to - $from).TotalSeconds
            $steps.Add([ordered]@{ seconds = $smallest; half = 'first'; rawCount = $a.RawCount; saturated = $true })
            continue
        }
        if ($budget -le 0) { break }
        $b = Invoke-List -From $mid -To $to; $budget--
        if (-not (Test-Ok $b)) { $verdict = 'inconclusive'; $steps.Add([ordered]@{ seconds = ($to - $mid).TotalSeconds; half = 'second'; list = Get-ListSummary $b }); break }
        if ($b.Saturated) {
            $from = $mid; $smallest = ($to - $from).TotalSeconds
            $steps.Add([ordered]@{ seconds = $smallest; half = 'second'; rawCount = $b.RawCount; saturated = $true })
            continue
        }
        $steps.Add([ordered]@{ seconds = ($to - $from).TotalSeconds; firstHalfCount = $a.RawCount; secondHalfCount = $b.RawCount; saturated = $false })
        break
    }
    $script:Results['T07_saturation'] = [ordered]@{
        verdict                      = $verdict
        rawCountAtSaturation         = $w.Result.RawCount
        laterHalfShareOfSaturatedDay = $laterShare
        smallestSaturatedSeconds     = $smallest
        steps                        = $steps
        note                         = 'A later-half share near 1.0 suggests newest-first selection, near 0.0 oldest-first.'
    }
}

function Invoke-T08 {
    Write-Host '[T08] partition completeness'
    $cand = @($script:DayWindows | Where-Object {
            $_.Result.Outcome -eq 'ok' -and -not $_.Result.Saturated -and $_.Result.Messages.Count -ge 20 -and $_.Result.OutOfWindow -eq 0
        } | Sort-Object { $_.DaysAgo })
    if (-not $cand.Count) {
        $script:Results['T08_partition'] = [ordered]@{ verdict = 'not_run'; note = 'No valid, unsaturated 24 h window with >= 20 records.' }
        return
    }
    $w = $cand[0]
    $mid = $w.From.AddSeconds([math]::Floor(($w.To - $w.From).TotalSeconds / 2))
    $repeat = Invoke-List -From $w.From -To $w.To
    $left = Invoke-List -From $w.From -To $mid
    $right = Invoke-List -From $mid -To $w.To

    $queries = [ordered]@{ repeat = Get-ListSummary $repeat; left = Get-ListSummary $left; right = Get-ListSummary $right }
    $allOk = (Test-Ok $repeat) -and (Test-Ok $left) -and (Test-Ok $right) -and -not $left.Saturated -and -not $right.Saturated
    if (-not $allOk) {
        $script:Results['T08_partition'] = [ordered]@{ verdict = 'inconclusive'; reason = 'At least one query failed, was invalid or saturated.'; queries = $queries }
        return
    }
    $whole = Get-IdSet $w.Result.Messages
    $again = Get-IdSet $repeat.Messages
    $l = Get-IdSet $left.Messages
    $r = Get-IdSet $right.Messages
    $union = [System.Collections.Generic.HashSet[string]]::new($l, [System.StringComparer]::Ordinal)
    $union.UnionWith($r)
    $overlap = [System.Collections.Generic.HashSet[string]]::new($l, [System.StringComparer]::Ordinal)
    $overlap.IntersectWith($r)
    $outside = $left.OutOfWindow + $right.OutOfWindow + $repeat.OutOfWindow
    $pass = $whole.SetEquals($again) -and $union.SetEquals($whole) -and $overlap.Count -eq 0 -and $outside -eq 0

    $script:PartitionWindow = $w
    $script:Results['T08_partition'] = [ordered]@{
        verdict          = if ($pass) { 'pass' } else { 'fail' }
        wholeCount       = $whole.Count
        repeatEqual      = $whole.SetEquals($again)
        leftCount        = $l.Count
        rightCount       = $r.Count
        unionEqualsWhole = $union.SetEquals($whole)
        overlapCount     = $overlap.Count
        outOfWindow      = $outside
        queries          = $queries
    }
}

function Invoke-T09 {
    Write-Host '[T09] boundary semantics'
    if (-not $script:PartitionWindow) {
        $script:Results['T09_boundary'] = [ordered]@{ verdict = 'not_run'; note = 'Requires a passing T08 window.' }
        return
    }
    $m = @($script:PartitionWindow.Result.Messages)[0]
    $ts = [datetimeoffset]::FromUnixTimeSeconds($m.Created.ToUnixTimeSeconds())
    $own = Invoke-List -From $ts -To $ts.AddSeconds(1)
    $prev = Invoke-List -From $ts.AddSeconds(-1) -To $ts
    $next = Invoke-List -From $ts.AddSeconds(1) -To $ts.AddSeconds(2)
    $queries = [ordered]@{ ownSecond = Get-ListSummary $own; previousSecond = Get-ListSummary $prev; nextSecond = Get-ListSummary $next }
    if (-not ((Test-Ok $own) -and (Test-Ok $prev) -and (Test-Ok $next))) {
        $script:Results['T09_boundary'] = [ordered]@{ verdict = 'inconclusive'; reason = 'At least one query failed or was invalid.'; queries = $queries }
        return
    }
    $inOwn = (Get-IdSet $own.Messages).Contains($m.Id)
    $inPrev = (Get-IdSet $prev.Messages).Contains($m.Id)
    $inNext = (Get-IdSet $next.Messages).Contains($m.Id)
    $script:Results['T09_boundary'] = [ordered]@{
        verdict               = if ($inOwn -and -not $inPrev -and -not $inNext) { 'pass' } else { 'fail' }
        createdAtShape        = Get-TimeShape $m.CreatedRaw
        hasFractionalSeconds  = ($m.CreatedRaw -match '\.\d+')
        foundInOwnSecond      = $inOwn
        foundInPreviousSecond = $inPrev
        foundInNextSecond     = $inNext
        queries               = $queries
    }
}

function Invoke-T10 {
    Write-Host '[T10] detail contents'
    $all = Get-AllDayMessages
    if (-not $all.Count) {
        $script:Results['T10_details'] = [ordered]@{ verdict = 'not_run'; note = 'No valid list data from T05.' }
        return
    }
    $picked = [System.Collections.Generic.List[object]]::new()
    foreach ($st in 'bounced', 'blocked', 'deferred', 'dropped', 'delivered', 'processed') {
        $m = $all | Where-Object { $_.Status -eq $st } | Select-Object -First 1
        if ($m) { $picked.Add($m) }
    }
    $oldest = $all | Sort-Object { $_.Created } | Select-Object -First 1
    if ($oldest -and -not ($picked | Where-Object { $_.Id -ceq $oldest.Id })) { $picked.Add($oldest) }

    $items = [System.Collections.Generic.List[object]]::new()
    $i = 0
    foreach ($m in $picked) {
        $d = Invoke-Detail -MessageId $m.Id
        $summary = Get-DetailSummary $d $m.Status
        $summary['message'] = Get-Pseudonym $m.Id
        $summary['messageAgeDays'] = [math]::Round(([datetimeoffset]::UtcNow - $m.Created).TotalDays, 2)
        if ($i -lt 2 -and (Test-Ok $d)) {
            $d2 = Invoke-Detail -MessageId $m.Id
            if (Test-Ok $d2) {
                $second = Get-DetailSummary $d2 $m.Status
                $a = [System.Collections.Generic.HashSet[string]]::new([string[]]@($summary.eventIdSet))
                $b = [System.Collections.Generic.HashSet[string]]::new([string[]]@($second.eventIdSet))
                $summary['refetchEventIdsEqual'] = $a.SetEquals($b)
                $summary['refetchEventIdsSuperset'] = $b.IsSupersetOf($a)
            }
            else {
                $summary['refetch'] = [ordered]@{ verdict = 'inconclusive'; outcome = $d2.Outcome; httpStatus = $d2.HttpStatus }
            }
        }
        $items.Add($summary)
        $i++
    }
    $okCount = @($items | Where-Object { $_.outcome -in 'ok', 'ok_empty' }).Count
    $script:Results['T10_details'] = [ordered]@{
        verdict = if ($okCount -eq $items.Count) { 'complete' } elseif ($okCount -gt 0) { 'partial' } else { 'fail' }
        items   = $items
    }
}

function Invoke-T11 {
    Write-Host '[T11] detail error handling'
    $fake = 'sentbook-probe-' + [guid]::NewGuid().ToString('N')
    $r1 = Invoke-Detail -MessageId $fake
    $r2 = Invoke-Detail -MessageId 'sentbook-probe/slash'
    $script:Results['T11_detail_errors'] = [ordered]@{
        nonexistent = [ordered]@{ outcome = $r1.Outcome; httpStatus = $r1.HttpStatus; error = $r1.ErrorInfo }
        slashInId   = [ordered]@{ outcome = $r2.Outcome; httpStatus = $r2.HttpStatus; error = $r2.ErrorInfo }
    }
}

function Invoke-T12 {
    Write-Host '[T12] subuser context comparison'
    if (-not $SubuserId) {
        $script:Results['T12_parent_comparison'] = [ordered]@{ verdict = 'not_applicable'; note = 'Requires -SubuserId.' }
        return
    }
    $to = Get-UtcSeconds -OffsetMinutes -5
    $from = $to.AddDays(-1)
    $sub = Invoke-List -From $from -To $to -Scope session
    $par = Invoke-List -From $from -To $to -Scope parent
    $out = [ordered]@{ withSubuser = Get-ListSummary $sub; withoutSubuser = Get-ListSummary $par }
    if (-not ((Test-Ok $sub) -and (Test-Ok $par))) {
        $out['verdict'] = 'inconclusive'
        $script:Results['T12_parent_comparison'] = $out
        return
    }
    $a = Get-IdSet $sub.Messages
    $b = Get-IdSet $par.Messages
    $overlap = [System.Collections.Generic.HashSet[string]]::new($a, [System.StringComparer]::Ordinal)
    $overlap.IntersectWith($b)
    $out['verdict'] = 'observed'
    $out['overlap'] = $overlap.Count
    $sample = @($sub.Messages)[0]
    if ($sample) {
        $d1 = Invoke-Detail -MessageId $sample.Id -Scope session
        $d2 = Invoke-Detail -MessageId $sample.Id -Scope parent
        $out['detailWithSubuserParam'] = [ordered]@{ outcome = $d1.Outcome; httpStatus = $d1.HttpStatus; error = $d1.ErrorInfo }
        $out['detailWithoutSubuserParam'] = [ordered]@{ outcome = $d2.Outcome; httpStatus = $d2.HttpStatus; error = $d2.ErrorInfo }
    }
    $script:Results['T12_parent_comparison'] = $out
}

function Invoke-T14 {
    Write-Host '[T14] negative scope check'
    $other = Read-Host -AsSecureString -Prompt 'Second API key WITHOUT Email Activity access (hidden, memory only)'
    try {
        if ($other.Length -eq 0) {
            $script:Results['T14_scope_negative'] = [ordered]@{ verdict = 'not_run'; note = 'No key entered.' }
            return
        }
        $to = Get-UtcSeconds
        $l = Invoke-List -From $to.AddHours(-1) -To $to -Limit 1 -Class 'list-negative' -Key $other
        $script:Results['T14_scope_negative'] = [ordered]@{
            verdict = if ($l.HttpStatus -in 401, 403) { 'pass' } elseif (Test-Ok $l) { 'fail' } else { 'unexpected' }
            list    = Get-ListSummary $l
        }
    }
    finally {
        $other.Dispose()
    }
}

function Invoke-T15 {
    Write-Host '[T15] controlled message (interactive)'
    $token = ([Convert]::ToHexString([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(8))).ToLowerInvariant()
    $subject = "Sentbook probe $token"
    Write-Host ''
    Write-Host 'Send exactly ONE email, through your normal sending setup, to a mailbox you control,' -ForegroundColor Cyan
    Write-Host 'with exactly this subject (no other text in the subject):' -ForegroundColor Cyan
    Write-Host "    $subject" -ForegroundColor White
    Write-Host ''
    $address = Read-Host -Prompt 'Recipient address you will use (kept in memory only, never written)'
    if ($address -notmatch '^[^\s"\\@]{1,64}@[^\s"\\@]{1,253}\.[^\s"\\@]{2,63}$') {
        $script:Results['T15_controlled_message'] = [ordered]@{ verdict = 'not_run'; note = 'Address rejected by the safety pattern.' }
        return
    }
    $windowStart = Get-UtcSeconds -OffsetMinutes -2
    [void](Read-Host -Prompt 'Send the email now, then press Enter')
    $sentAt = [datetimeoffset]::UtcNow
    $deadline = $sentAt.AddMinutes($ControlledMessageMinutes)

    $id = $null
    $created = $null
    $firstSeen = $null
    $lastStatus = $null
    $failures = 0
    $verdict = 'not_found'
    $timeline = [System.Collections.Generic.List[object]]::new()
    try {
        while ([datetimeoffset]::UtcNow -lt $deadline) {
            $to = Get-UtcSeconds -OffsetMinutes 1
            if (-not $id) {
                $extra = 'to_email = "{0}" AND subject = "{1}"' -f $address, $subject
                $l = Invoke-List -From $windowStart -To $to -Limit 10 -Extra $extra -Class 'list-controlled'
            }
            else {
                $l = Invoke-List -From $windowStart -To $to -Limit 10 -Extra ('sg_message_id = "{0}"' -f $id) -Class 'list-controlled'
            }
            if (-not (Test-Ok $l)) {
                $failures++
                if ($failures -ge 3) { $verdict = 'inconclusive'; break }
                Start-Sleep -Seconds 30
                continue
            }
            if (-not $id) {
                $hits = @($l.Messages | Where-Object { $_.Subject -is [string] -and $_.Subject -ceq $subject })
                if ($hits.Count -gt 1) { $verdict = 'ambiguous'; break }
                if ($hits.Count -eq 1) {
                    if ($hits[0].Id -match '["\\]') { $verdict = 'unsupported_id_characters'; break }
                    $id = $hits[0].Id
                    $created = $hits[0].Created
                    $firstSeen = [datetimeoffset]::UtcNow
                }
            }
            if ($id) {
                $current = @($l.Messages | Where-Object { $_.Id -ceq $id })
                if ($current.Count -eq 1) {
                    $status = $current[0].Status
                    if ($status -ne $lastStatus) {
                        $d = Invoke-Detail -MessageId $id -Class 'detail-controlled'
                        $types = @()
                        if (Test-Ok $d) { $types = @($d.Events | ForEach-Object { Get-SafeName (Get-Prop $_ 'event') }) }
                        $detailSubject = Get-Prop $d.Json 'subject'
                        $timeline.Add([ordered]@{
                            secondsAfterSend     = [int]([datetimeoffset]::UtcNow - $sentAt).TotalSeconds
                            listStatus           = $status
                            detailOutcome        = $d.Outcome
                            detailStatus         = Get-SafeName (Get-Prop $d.Json 'status')
                            detailIdMatches      = $d.IdMatches
                            detailSubjectMatches = ($detailSubject -is [string] -and $detailSubject -ceq $subject)
                            detailEventTypes     = $types
                        })
                        $lastStatus = $status
                    }
                    if ($status -in $script:FinalStatuses) { $verdict = 'observed_final'; break }
                }
            }
            Start-Sleep -Seconds 30
        }
    }
    finally {
        $address = $null
        $subject = $null
    }
    if ($id -and $verdict -eq 'not_found') { $verdict = 'observed_not_final' }
    $script:Results['T15_controlled_message'] = [ordered]@{
        verdict                 = $verdict
        message                 = if ($id) { Get-Pseudonym $id } else { $null }
        createdMinusSentSeconds = if ($created) { [int]($created - $sentAt).TotalSeconds } else { $null }
        firstSeenAfterSendSec   = if ($firstSeen) { [int]($firstSeen - $sentAt).TotalSeconds } else { $null }
        pollIntervalSeconds     = 30
        timeline                = $timeline
        note                    = 'Identified by a unique subject token, then tracked by message ID. Resolution is limited by the poll interval.'
    }
}

function Invoke-T02 {
    $out = [ordered]@{
        resetInterpretation = 'Not inferred. Compare rlReset samples with the Date header and with when rlRemaining returns to rlLimit.'
    }
    $classes = @($script:RequestLog | ForEach-Object { $_.class } | Sort-Object -Unique)
    foreach ($cls in $classes) {
        $entries = @($script:RequestLog | Where-Object { $_.class -eq $cls })
        $outcomes = [ordered]@{}
        $statuses = [ordered]@{}
        foreach ($e in $entries) {
            Add-Count $outcomes ([string]$e.outcome)
            Add-Count $statuses ([string]$e.httpStatus)
        }
        $ms = @($entries | ForEach-Object { [long]$_.ms } | Sort-Object)
        $out[$cls] = [ordered]@{
            requests         = $entries.Count
            outcomes         = $outcomes
            httpStatuses     = $statuses
            limitValues      = @($entries | ForEach-Object { $_.rlLimit } | Where-Object { $_ } | Sort-Object -Unique)
            resetSamples     = @($entries | Where-Object { $_.rlReset } | Select-Object -Last 8 | ForEach-Object {
                    [ordered]@{ seq = $_.seq; limit = $_.rlLimit; remaining = $_.rlRemaining; reset = $_.rlReset; date = $_.date }
                })
            retryAfterValues = @($entries | ForEach-Object { $_.retryAfter } | Where-Object { $_ } | Sort-Object -Unique)
            p50ms            = if ($ms.Count) { $ms[[int][math]::Floor($ms.Count / 2)] } else { $null }
            maxMs            = if ($ms.Count) { $ms[-1] } else { $null }
            maxBytes         = (@($entries | ForEach-Object { $_.bytes } | Where-Object { $null -ne $_ }) | Measure-Object -Maximum).Maximum
        }
    }
    $transitions = [System.Collections.Generic.List[object]]::new()
    for ($i = 1; $i -lt $script:RequestLog.Count -and $transitions.Count -lt 12; $i++) {
        $a = $script:RequestLog[$i - 1]
        $b = $script:RequestLog[$i]
        if ($a.class -ne $b.class -and $a.rlRemaining -and $b.rlRemaining) {
            $transitions.Add([ordered]@{
                from = $a.class; to = $b.class
                remainingBefore = $a.rlRemaining; remainingAfter = $b.rlRemaining
                limitBefore = $a.rlLimit; limitAfter = $b.rlLimit
            })
        }
    }
    $out['classTransitions'] = $transitions
    $out['note'] = 'remainingAfter = remainingBefore - 1 across classes suggests a shared counter; a jump suggests separate counters.'
    $script:Results['T02_rate_limits'] = $out
}

# --------------------------------------------------------------------------
# Report
# --------------------------------------------------------------------------

function Save-Report([string]$Directory, [bool]$Completed) {
    try { Invoke-T02 } catch { $script:Results['T02_rate_limits'] = [ordered]@{ verdict = 'error'; errorType = $_.Exception.GetType().Name } }
    $report = [ordered]@{
        tool          = 'sentbook-sendgrid-api-probe'
        reportVersion = 2
        runId         = $script:RunId
        startedAt     = $script:StartedAt.ToString('o')
        finishedAt    = [datetimeoffset]::UtcNow.ToString('o')
        completed     = $Completed
        haltReason    = $script:HaltReason
        context       = [ordered]@{
            label        = $Label
            region       = $Region
            apiHost      = ([uri]$script:BaseUrl).Host
            subuserScope = [bool]$SubuserId
        }
        settings      = [ordered]@{
            days                     = $Days
            on429                    = $On429
            minRemaining             = $MinRemaining
            maxRequests              = $MaxRequests
            includeParentComparison  = [bool]$IncludeParentComparison
            includeScopeNegative     = [bool]$IncludeScopeNegative
            includeControlledMessage = [bool]$IncludeControlledMessage
        }
        environment   = [ordered]@{
            powershell = $PSVersionTable.PSVersion.ToString()
            platform   = [string]$PSVersionTable.Platform
        }
        requestCount  = $script:RequestCount
        results       = $script:Results
        requestLog    = $script:RequestLog
    }
    $scopeTag = if ($SubuserId) { 'subuser' } else { 'account' }
    $file = Join-Path $Directory ('{0}-{1}-{2}.json' -f $Region, $scopeTag, [datetimeoffset]::UtcNow.ToString('yyyyMMdd-HHmmss'))
    $report | ConvertTo-Json -Depth 16 | Set-Content -LiteralPath $file -Encoding utf8NoBOM
    return $file
}

# --------------------------------------------------------------------------
# Main
# --------------------------------------------------------------------------

$outRoot = Assert-OutsideRepository $OutputDirectory
$contextDir = Join-Path $outRoot $Label
New-Item -ItemType Directory -Force -Path $contextDir | Out-Null

Write-Host ''
Write-Host 'Sentbook SendGrid Email Logs probe (read-only)' -ForegroundColor Cyan
Write-Host "  Context : label=$Label region=$Region scope=$(if ($SubuserId) { 'subuser' } else { 'account' })"
Write-Host "  API host: $(([uri]$script:BaseUrl).Host)"
Write-Host "  Limits  : max $MaxRequests requests, stop below $MinRemaining remaining, on 429: $On429"
Write-Host "  Reports : $contextDir"
Write-Host ''

$script:Key = Read-Host -AsSecureString -Prompt 'Temporary restricted API key (input hidden, memory only)'
if ($null -eq $script:Key -or $script:Key.Length -eq 0) {
    Write-Warning 'No key entered. Nothing was sent.'
    exit 2
}

$completed = $false
$exitCode = 0
try {
    if (Invoke-T01) {
        Invoke-T03
        Invoke-T04
        Invoke-T05
        Invoke-T07
        Invoke-T08
        Invoke-T09
        Invoke-T10
        Invoke-T11
        if ($IncludeParentComparison) { Invoke-T12 }
        if ($IncludeScopeNegative) { Invoke-T14 }
        if ($IncludeControlledMessage) { Invoke-T15 }
    }
    else {
        Write-Warning 'The list call did not return a valid response. Remaining tests skipped; see T01 in the report.'
        $exitCode = 1
    }
    $completed = $true
}
catch {
    if ($script:HaltReason) {
        Write-Warning "Probe stopped safely: $($script:HaltReason). A partial report is saved."
        $exitCode = 3
    }
    else {
        $script:HaltReason = 'unexpected-error:' + $_.Exception.GetType().Name
        Write-Warning ("Unexpected error ({0}) at line {1}. Details suppressed to avoid leaking data. A partial report is saved." -f $_.Exception.GetType().Name, $_.InvocationInfo.ScriptLineNumber)
        $exitCode = 4
    }
}
finally {
    if ($script:Key) { $script:Key.Dispose(); $script:Key = $null }
    $script:DayWindows.Clear()
    $script:PartitionWindow = $null
    $reportFile = Save-Report -Directory $contextDir -Completed $completed
    Write-Host ''
    Write-Host "Report saved: $reportFile" -ForegroundColor Green
    Write-Host 'Review it before sharing. Then delete the temporary API key in the provider UI.'
}
exit $exitCode
