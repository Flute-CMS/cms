<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/readme/header-dark.png">
    <img src=".github/readme/header-light.png" alt="Flute" width="100%">
  </picture>
</p>

<h3 align="center">CMS для сообществ игровых серверов на своём хостинге</h3>

<p align="center">
  <img src="https://img.shields.io/badge/version-2.0-fb691e?style=flat-square" alt="Версия 2.0">
  <img src="https://img.shields.io/badge/php-8.2%2B-777bb4?style=flat-square" alt="PHP 8.2+">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-PolyForm%20Shield%201.0-555?style=flat-square" alt="Лицензия PolyForm Shield 1.0"></a>
  <a href="https://docs.flute-cms.com/ru/start/install"><img src="https://img.shields.io/badge/docs-docs.flute--cms.com-fb691e?style=flat-square" alt="Документация"></a>
  <a href="https://community.flute-cms.com"><img src="https://img.shields.io/badge/community-forum-555?style=flat-square" alt="Сообщество"></a>
  <a href="https://flute-cms.com/market"><img src="https://img.shields.io/badge/marketplace-modules%20%26%20themes-555?style=flat-square" alt="Маркетплейс"></a>
</p>

<p align="center">
  <a href="https://flute-cms.com">Сайт</a> · <a href="https://flute-cms.com/market">Маркетплейс</a> · <a href="README.md">English</a>
</p>

Flute это бесплатная CMS для сообществ игровых серверов, которая ставится на ваш хостинг. В одном движке собраны сайт с онлайном серверов, магазин, форум и админка, через которую всем этим управляют. Страницы собираются в визуальном редакторе, а чего не хватает, добавят модули и темы из маркетплейса.

<p align="center">
  <a href="https://docs.flute-cms.com/ru/"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-docs-ru-dark.png"><img src=".github/readme/btn-docs-ru-light.png" alt="Документация" width="300"></picture></a>
  <a href="https://community.flute-cms.com"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-community-ru-dark.png"><img src=".github/readme/btn-community-ru-light.png" alt="Сообщество" width="300"></picture></a>
  <a href="https://community.flute-cms.com/forum"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-forum-ru-dark.png"><img src=".github/readme/btn-forum-ru-light.png" alt="Форум" width="300"></picture></a>
  <a href="https://community.flute-cms.com/translate"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-translate-ru-dark.png"><img src=".github/readme/btn-translate-ru-light.png" alt="Переводы" width="300"></picture></a>
  <a href="https://community.flute-cms.com/issues"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-bugs-ru-dark.png"><img src=".github/readme/btn-bugs-ru-light.png" alt="Баг-репорты" width="300"></picture></a>
  <a href="https://discord.gg/BcBMeVJJsd"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/btn-discord-ru-dark.png"><img src=".github/readme/btn-discord-ru-light.png" alt="Discord" width="300"></picture></a>
</p>

> [!NOTE]
> Разработка идёт в ветке `early`. В ветке `main` лежат стабильные релизы.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/home-dark.webp">
  <img src=".github/readme/home-light.webp" alt="Главная сообщества на несколько игр в стандартной теме">
</picture>

<p align="center"><sub>Northside, вымышленное сообщество с серверами CS2 и Minecraft, в стандартной теме.</sub></p>

## Что внутри

### У каждого проекта свой вид

С движком идут шесть тем: стандартная и пять игровых. На анимации три вымышленных сообщества: Minecraft-сервер, CS2-проект и хаб на несколько игр.

<img src=".github/readme/studio-themes.gif" alt="Три сайта на Flute" width="100%">

### Страницу правят прямо на странице

Кликните по блоку и меняйте его в панели слева, превью обновляется по ходу ввода. Цвета, шрифты, светлая и тёмная схема настраиваются там же.

<img src=".github/readme/studio-edit.gif" alt="Правка слайда в Студии" width="100%">

### Серверы с живым онлайном

У серверов на Source (CS2, CS:GO, TF2), GoldSrc и Minecraft видно карту, игроков и кнопку подключения. Игрок отбирает серверы по режиму и копирует адрес в один клик.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/readme/servers-dark.webp">
  <img src=".github/readme/servers-light.webp" alt="Страница мониторинга серверов" width="100%">
</picture>

### Магазин с балансом на сайте

Игроки пополняют баланс через платёжные шлюзы на Omnipay и тратят его на привилегии, наборы и кейсы.

<img src=".github/readme/theme-classic.webp" alt="CS2-сообщество с кейсами на главной" width="100%">

### Одна админка на всё

На главной видно, что требует внимания, а ⌘K находит игрока, роль, настройку или раздел. Там же роли и права, аналитика и обновление в один клик.

<img src=".github/readme/admin-tour.gif" alt="Проход по админ-панели" width="100%">

### Установка из браузера

Веб-установщик проведёт по шагам для FASTPANEL, ispmanager, HestiaCP, cPanel, Plesk или своего сервера по SSH.

<img src=".github/readme/installer.webp" alt="Веб-установщик" width="100%">

## Быстрый старт

```bash
git clone https://github.com/flute-cms/cms.git && cd cms
composer install
php flute serve
```

Откройте `http://127.0.0.1:8088`, дальше всё покажет установщик.

## Документация

С чего начать: [требования](https://docs.flute-cms.com/ru/start/requirements) · [установка](https://docs.flute-cms.com/ru/start/install) · [Docker](https://docs.flute-cms.com/ru/start/docker) · [первые шаги](https://docs.flute-cms.com/ru/start/first-steps)

Разработка: [архитектура](https://docs.flute-cms.com/ru/dev/architecture) · [модули](https://docs.flute-cms.com/ru/dev/modules) · [CLI](https://docs.flute-cms.com/ru/reference/cli) · [перенос модуля с 1.x на 2.0](https://docs.flute-cms.com/ru/modules/adapting-to-2-0) · [сообщество](https://docs.flute-cms.com/ru/community)

## Сообщество и обратная связь

Ошибки, идеи и переводы принимаются на [community.flute-cms.com](https://community.flute-cms.com). Issues и pull requests на GitHub никто не читает, ответа там не будет.

| Что у вас | Куда писать |
|---|---|
| Ошибка | [Баги](https://community.flute-cms.com/issues). Опишите шаги, версии Flute и PHP и что ожидали увидеть |
| Идея или вопрос | [Форум](https://community.flute-cms.com/forum) |
| Неверная строка или нет нужного языка | [Переводы](https://community.flute-cms.com/translate) |
| Модуль или тема, которыми хотите поделиться или продать | [Маркетплейс](https://flute-cms.com/market) |
| Вопрос, на который нужен быстрый ответ | [Discord](https://discord.gg/BcBMeVJJsd) |

Нашли, как исправить код? Приложите правку к баг-репорту.

Пишете модуль или тему? Правила кода лежат во вложенных `AGENTS.md`, начните с [`AGENTS.md`](AGENTS.md) и [руководства по модулям](https://docs.flute-cms.com/ru/dev/modules).

## Безопасность

Если вы обнаружили уязвимость, напишите на [flamesworkk@gmail.com](mailto:flamesworkk@gmail.com). Не публикуйте её в баг-репортах и на форуме: они открыты всем. Все вопросы безопасности будут оперативно рассмотрены.

## Игры

Плагин на игровом сервере связывает его с сайтом через GameLink: отправляет онлайн, статистику и наказания, выполняет команды сайта вроде банов и выдачи привилегий, а игроки привязывают аккаунт и открывают меню сайта прямо в игре.

<p align="center">
  <a href="https://github.com/Flute-CMS/flute-cs2"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-cs2-ru-dark.png"><img src=".github/readme/game-cs2-ru-light.png" alt="Counter-Strike 2" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-source"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-source-ru-dark.png"><img src=".github/readme/game-source-ru-light.png" alt="Игры на Source" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-cs16"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-cs16-ru-dark.png"><img src=".github/readme/game-cs16-ru-light.png" alt="Counter-Strike 1.6" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-gmod"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-gmod-ru-dark.png"><img src=".github/readme/game-gmod-ru-light.png" alt="Garry's Mod" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-rust"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-rust-ru-dark.png"><img src=".github/readme/game-rust-ru-light.png" alt="Rust" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-samp"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-samp-ru-dark.png"><img src=".github/readme/game-samp-ru-light.png" alt="SA-MP" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-fivem"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-fivem-ru-dark.png"><img src=".github/readme/game-fivem-ru-light.png" alt="FiveM" width="300"></picture></a>
  <a href="https://github.com/Flute-CMS/flute-minecraft"><picture><source media="(prefers-color-scheme: dark)" srcset=".github/readme/game-minecraft-ru-dark.png"><img src=".github/readme/game-minecraft-ru-light.png" alt="Minecraft" width="300"></picture></a>
</p>

## Лицензия

Flute распространяется по лицензии [PolyForm Shield 1.0.0](LICENSE). Движок можно ставить, менять и использовать для своих проектов, в том числе коммерческих. Делать на его основе продукт или сервис, который конкурирует с Flute, нельзя.

### Встроенные наборы иконок

| Набор | Лицензия |
| --- | --- |
| [Solar](https://www.figma.com/community/file/1166831539721848736), 480 Design | [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) |
| [Phosphor Icons](https://phosphoricons.com) | MIT |
| [Lucide](https://lucide.dev) | ISC |
| [Tabler Icons](https://tabler.io/icons) | MIT |
| [Font Awesome Free](https://fontawesome.com) | CC BY 4.0 (иконки) |
| [Simple Icons](https://simpleicons.org) | CC0 1.0 |

---

<p align="center">Создано <a href="https://github.com/FlamesONE">Flames</a></p>
