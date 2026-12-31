# 项目命令集（自 pre_build.sh 迁移）

# 列出全部配方
default:
    @just --list

# 依据 .env 生成 .envrc 模板（export 导出、值全部置空，末尾保留 dotenv_if_exists）
envrc:
    #!/usr/bin/env bash
    if [ -f ".env" ]; then
        cp .env .envrc
        sed -i '/^# source \.env/d' .envrc
        sed -i "s@\=.*@\=@" .envrc
        sed -i -E 's/^([A-Za-z_][A-Za-z0-9_]*)=/export \1=/' .envrc
        grep -q '^dotenv_if_exists' .envrc || printf '\n# 由 .env 加载实际凭据\ndotenv_if_exists\n' >> .envrc
    fi

# 校验 composer.json
validate:
    composer validate --strict

# 静态分析（phpstan）
stan:
    vendor/bin/phpstan analyse src tests

# 自动修正代码风格（php-cs-fixer）
fix:
    vendor/bin/php-cs-fixer fix --verbose

# 运行全量测试（存在 .env 时加载真实凭据）
test:
    #!/usr/bin/env bash
    if [ -f "./.env" ]; then
        # shellcheck disable=SC1091
        . ./.env
        vendor/bin/phpunit tests --verbose
    fi

# 预构建全流程：envrc → validate → stan → fix → test
pre-build: envrc validate stan fix test
