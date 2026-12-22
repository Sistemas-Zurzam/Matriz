pipeline {
    agent { label 'build' }

    options {
        disableConcurrentBuilds()
        timestamps()
    }

    stages {
        stage('Validar agente') {
            steps {
                sh '''
                    set -Eeuo pipefail
                    export PATH=/opt/php/8.4/bin:/opt/node/24:$PATH
                    php --version && composer --version && node --version && npm --version
                    # Las pruebas usan SQLite en memoria (backend/phpunit.xml).
                    php -m | grep -qi '^pdo_sqlite$' || { echo "El PHP del agente no tiene pdo_sqlite." >&2; exit 1; }
                '''
            }
        }

        stage('Backend') {
            steps {
                dir('backend') {
                    sh '''
                        set -Eeuo pipefail
                        export PATH=/opt/php/8.4/bin:$PATH
                        cp .env.example .env
                        composer install --no-interaction --prefer-dist --no-progress
                        php artisan key:generate
                        php artisan jwt:secret --force
                        php -d max_execution_time=0 -d memory_limit=1G artisan test
                    '''
                }
            }
        }

        stage('Frontend') {
            steps {
                dir('frontend') {
                    sh '''
                        set -Eeuo pipefail
                        export PATH=/opt/node/24:$PATH
                        rm -rf dist
                        npm ci --no-audit --no-fund
                        VITE_API_URL=/api npm run build
                        test -f dist/index.html
                        tar -C dist -czf ../frontend-dist.tar.gz .
                    '''
                }
            }
        }

        stage('Desplegar') {
            // main -> /var/www/gestion (gestion.zurzam.com); dev -> /var/www/Matriz (uat.zurzam.com).
            when { anyOf { branch 'main'; branch 'dev' } }
            environment {
                DEPLOY_ENV = "${env.BRANCH_NAME == 'main' ? 'gestion' : 'uat'}"
            }
            steps {
                // Matriz vive en el mismo droplet que el ERP: se usan sus credenciales SSH.
                withCredentials([
                    sshUserPrivateKey(credentialsId: 'erp-prod-ssh', keyFileVariable: 'SSH_KEY', usernameVariable: 'SSH_USER'),
                    string(credentialsId: 'erp-prod-host', variable: 'SSH_HOST'),
                    string(credentialsId: 'erp-prod-port', variable: 'SSH_PORT'),
                    string(credentialsId: 'erp-prod-known-hosts', variable: 'KNOWN_HOSTS')
                ]) {
                    sh '''
                        set -Eeuo pipefail
                        install -m 700 -d "$HOME/.ssh"
                        KNOWN_HOSTS_FILE="$(mktemp)"
                        trap 'rm -f "$KNOWN_HOSTS_FILE"' EXIT
                        printf '%s\\n' "$KNOWN_HOSTS" > "$KNOWN_HOSTS_FILE"
                        chmod 600 "$KNOWN_HOSTS_FILE"

                        scp -i "$SSH_KEY" -P "$SSH_PORT" \
                          -o BatchMode=yes -o StrictHostKeyChecking=yes \
                          -o UserKnownHostsFile="$KNOWN_HOSTS_FILE" \
                          frontend-dist.tar.gz \
                          "$SSH_USER@$SSH_HOST:/tmp/matriz-frontend-${DEPLOY_ENV}-${GIT_COMMIT}.tar.gz"

                        ssh -i "$SSH_KEY" -p "$SSH_PORT" \
                          -o BatchMode=yes -o StrictHostKeyChecking=yes \
                          -o UserKnownHostsFile="$KNOWN_HOSTS_FILE" \
                          "$SSH_USER@$SSH_HOST" \
                          "sudo flock -w 1800 /var/lock/matriz-${DEPLOY_ENV}.lock /usr/local/sbin/deploy-matriz-${DEPLOY_ENV} '${GIT_COMMIT}' '/tmp/matriz-frontend-${DEPLOY_ENV}-${GIT_COMMIT}.tar.gz'"
                    '''
                }
            }
        }
    }

    post {
        cleanup {
            // El agente comparte disco con otros proyectos: no dejar vendor ni node_modules.
            deleteDir()
        }
    }
}
