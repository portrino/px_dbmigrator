# .ddev/.setup/project.sh — repo-owned customizations for `ddev install`
# (see project.sh.example).

# Test tools, so `ddev test` runs the extension's tests in every instance.
ADDITIONAL_PACKAGES=(
    'typo3/testing-framework:^9.7'
    'konradmichalik/ttt:^0.8'
)

# The default /usr/bin/mysql doesn't exist in the DDEV web container (/usr/local/bin)
TYPO3_SETTINGS=(
    'EXTENSIONS/px_dbmigrator/mysqlBinaryPath mysql'
)
