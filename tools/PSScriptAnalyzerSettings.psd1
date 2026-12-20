# PSScriptAnalyzer settings for the interactive maintenance scripts in tools/.
@{
    Severity     = @('Error', 'Warning')
    ExcludeRules = @(
        # The scripts are interactive console tools; coloured host output is intended.
        'PSAvoidUsingWriteHost',
        # Script-level parameters are read inside functions; the rule does not track script scope.
        'PSReviewUnusedParameter',
        # Internal helper names; not exported cmdlets.
        'PSUseSingularNouns',
        'PSUseShouldProcessForStateChangingFunctions'
    )
}
