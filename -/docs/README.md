# std-files-transfer — перенос файлов между окружениями

- **Namespace:** `std\filesTransfer`
- **Путь:** `modules/std-files-transfer`
- **Тип:** master
- **Зависимости:** системные `rsync`, `ssh`; ядро (`app()->getEnvConfig`, `env/host`, `env/user`); `std\log`.

## Назначение

Копирование файлов/каталогов **между окружениями** (local/dev/prod и т.п.) через `rsync` (с `ssh` для удалённых сторон). Обычно вызывается не напрямую, а из `std-tables-transfer` (чтобы перенести дамп БД), либо вручную/через командный центр.

## Узел `main` (`-/controllers/main.php`)

### `__create()`

На вход — направление переноса:
- `direction` — строка вида `"sourceEnv targetEnv"` (через пробел), либо
- `source` и `target` — имена окружений по отдельности.

Проверяет, что обе стороны заданы и **не совпадают** (`source and target are same`). При ошибке пишет в лог `std/files_transfer` и вызывает `lock()`.

### `run()`

Параметры: `paths` — список путей (относительно корня приложения) для переноса.

Логика:
1. Определяет `app()->getEnvFullName()` текущего окружения и какие стороны удалённые (`!= currentEnvFullName`).
2. Сравнивает `env/host` источника и цели (`sameHost`).
3. Выбирает шаблон `rsync`:

| Ситуация | Команда |
|---|---|
| обе стороны удалённые, один хост | `ssh {source_ssh} rsync -r {source_path} {target_path}` |
| обе удалённые, разные хосты | `ssh {source_ssh} rsync -rz {source_path} {target_ssh}:{target_path}` |
| обе локальные, один хост | `rsync -r {source_path} {target_path}` |
| источник удалённый, цель локальная | `rsync -rz {source_ssh}:{source_path} {target_path}` |
| источник локальный, цель удалённая | `rsync -rz {source_path} {target_ssh}:{target_path}` |

4. Корни путей: для удалённого окружения — `app/root`; для локального — `docker/services/php/root` (если `docker/use`), иначе `app/root`. Строка ssh — `env/user@env/host`.
5. По каждому пути запускает `proc_open(...)`, читает stderr, логирует команду и ошибки (`logs/std/files_transfer`), возвращает:
   ```php
   ['source'=>..., 'target'=>..., 'command'=>..., 'duration'=>... (ms)]
   ```
   (`duration` — `end_time($this->_nodeId(), true)`, таймер стартует в начале `run()`).

## Использование

- Из кода/командой: `call ['\std\filesTransfer main:run', ['source'=>'td3:local','target'=>'td3:prod','paths'=>['tmp/...sql']]]`.
- Из `std-tables-transfer`: шаг переноса дампа между окружениями.

## Роль в телепортаторе (планируется)

`std-files-transfer` — движок переноса «набора путей». В будущем его будет вызывать **универсальный телепортатор** (см. [`ROADMAP.md`](../../app/ROADMAP.md)): набор путей + окружения, доступные для записи + коллбэки до/после.

## Замечания и предосторожности

- **Выполняет shell-команды** (`rsync`/`ssh`) — следите за валидностью и безопасностью путей/окружений.
- Требует настроенного доступного `ssh` (ключи) и `rsync` на нужных хостах.
- Нет UI/моделей — только контроллер `main`.
- Текущее окружение уже в конфиге (`app/root`, `docker/*`, `env/host`, `env/user`); секреты не дублируются в модуле.

## 0.2.1

- L→R rsync с `--mkpath`.
