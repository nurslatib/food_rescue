# Репозиторий на GitHub и доступ для команды

## Что проверено перед публикацией

- До первого push репозиторий был только локальным. Remote `origin` — https://github.com/nurslatib/food_rescue (приватный).
- В истории git **никогда не было** `.env`, `auth.json`, ключей и сертификатов. Проверка шла по всем коммитам всех веток: `git log --all --name-only`. Единственный файл настроек в истории — `.env.example`.
- В `.env.example` нет настоящих секретов. `APP_KEY` пустой, а `DB_PASSWORD=password` — стандартный пароль локального контейнера Sail, снаружи он недоступен.
- `.env` указан в `.gitignore`, поэтому `git add .` его не захватит.

## Шаги на GitHub (делаете вы)

1. **Создать приватный репозиторий.** github.com → **New repository**:
   - Repository name: например `food-rescue`;
   - **Private**;
   - **не** ставить галочки «Add a README», «.gitignore», «license». Они создадут коммит на GitHub, и первый push не пройдёт из-за расхождения историй.
2. **Пригласить сокомандников.** Репозиторий → **Settings → Collaborators → Add people** → ввести их логины на GitHub. Им придёт приглашение на почту, его нужно принять. В приватный репозиторий личного аккаунта приглашённые получают права на запись.
3. **Настроить вход с вашего компьютера** (один раз, в терминале Ubuntu). Есть два варианта:
   - через GitHub CLI: `gh auth login` → GitHub.com → HTTPS → Login with a web browser;
   - через SSH-ключ: `ssh-keygen -t ed25519`, затем содержимое `~/.ssh/id_ed25519.pub` добавить в GitHub → **Settings → SSH and GPG keys**.
4. **Указать своё имя и почту для коммитов.** Удобно взять скрытый адрес GitHub: **Settings → Emails → «Keep my email addresses private»**, адрес вида `<ID>+login@users.noreply.github.com`. ID — число из вашего аккаунта (`gh api user --jq .id`), а не образец `12345`: иначе коммиты не привяжутся к профилю.
   ```bash
   git config user.name "Ваше имя"
   git config user.email "<ID>+login@users.noreply.github.com"
   ```
   До первого push автор во всех коммитах был переписан на `Nursultan <161334458+nurslatib@users.noreply.github.com>`. После публикации историю больше не переписываем: у сокомандников она разойдётся с их копиями.
5. **Сообщить адрес репозитория** (`https://github.com/<логин>/food-rescue.git` или `git@github.com:<логин>/food-rescue.git`). После этого подключить remote и отправить код:
   ```bash
   git remote add origin <адрес>
   git push -u origin main
   ```

## Что делают сокомандники

1. Принимают приглашение (письмо от GitHub или github.com/notifications).
2. Ставят WSL2 и Docker Desktop (на Windows) и клонируют **внутри Ubuntu**: `git clone <адрес>`.
3. Дальше — раздел «Установка с нуля» в [README.md](../README.md).
4. Свой `.env` каждый создаёт из `.env.example` сам. В git его не добавлять.
