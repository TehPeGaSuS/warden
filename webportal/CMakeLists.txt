# The portal is a PHP site served by the admin's own web server, so it is
# installed as plain files rather than built. Only lib/config.php is edited by
# the admin, and it is shipped as config.example.php (and never installed over
# an existing config.php); everything else is code and is replaced on upgrade,
# like the modules and the translations.

install(
  DIRECTORY public/
  DESTINATION "${DATA_DIR}/webportal/public"
  FILES_MATCHING
    PATTERN "*.php"
    PATTERN "*.svg"
    PATTERN "*.css"
    PATTERN "*.ico"
)

# config.php is the admin's own and must never be overwritten; a developer
# checkout usually has one, so exclude it explicitly rather than by luck.
install(
  DIRECTORY lib/
  DESTINATION "${DATA_DIR}/webportal/lib"
  FILES_MATCHING
    PATTERN "config.php" EXCLUDE
    PATTERN "*.php"
)

install(
  FILES lib/.htaccess
  DESTINATION "${DATA_DIR}/webportal/lib"
)

install(
  DIRECTORY deploy/
  DESTINATION "${DATA_DIR}/webportal/deploy"
  FILES_MATCHING
    PATTERN "*.conf"
    PATTERN "*.sh"
)

install(
  FILES README.md
  DESTINATION "${DATA_DIR}/webportal"
)
