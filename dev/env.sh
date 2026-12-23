# Sourced by the other scripts. PS_MAJOR=8 selects a second, separate shop with PrestaShop 8.
PS_MAJOR=${PS_MAJOR:-9}
case $PS_MAJOR in
  9) R=${PS_ENV:-$HOME/ps-env}; PORT=${PORT:-8080}; DB_PORT=${DB_PORT:-3306} ;;
  8) R=${PS_ENV:-$HOME/ps8-env}; PORT=${PORT:-8081}; DB_PORT=${DB_PORT:-3307} ;;
  *) echo "PS_MAJOR must be 8 or 9"; exit 1 ;;
esac
export PS_MAJOR PORT
