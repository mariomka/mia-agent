const toRelative = file => {
  const cwd = process.cwd()

  return file.startsWith(cwd) ? file.slice(cwd.length + 1) : file
}

const quote = files => files.map(file => `'${file}'`).join(' ')

const match = (files, pattern) => files.filter(file => pattern.test(file))

// Mirrors the paths rector.php and phpstan.neon scan.
const FRONTEND = /^resources\/.+\.(ts|js|mjs|vue)$/
const PRETTIER = /^resources\/.+\.(ts|js|mjs|vue|css|json)$/
const RECTOR = /^(app|bootstrap|config|database|public|routes|tests)\/.+\.php$/
const PHPSTAN = /^(app|bootstrap|config|database|public|routes)\/.+\.php$/

export default stagedFiles => {
  const files = stagedFiles.map(toRelative)
  const commands = []

  const frontend = match(files, FRONTEND)
  const prettier = match(files, PRETTIER)
  const php = match(files, RECTOR)
  const phpstan = match(files, PHPSTAN)

  if (frontend.length > 0) {
    commands.push(`eslint --fix --no-warn-ignored ${quote(frontend)}`)
  }

  if (prettier.length > 0) {
    commands.push(`prettier --write --ignore-unknown ${quote(prettier)}`)
  }

  if (php.length > 0) {
    commands.push(`php -d memory_limit=2G vendor/bin/rector process ${quote(php)} --no-progress-bar`)
    commands.push(`php -d memory_limit=2G vendor/bin/pint ${quote(php)}`)
  }

  if (phpstan.length > 0) {
    commands.push(`php vendor/bin/phpstan analyse ${quote(phpstan)} --no-progress --memory-limit=2G`)
  }

  return commands
}
