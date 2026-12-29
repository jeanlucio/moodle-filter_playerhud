# Moodle Filter PlayerHUD

![Moodle](https://img.shields.io/badge/Moodle-4.5%2B-orange?style=flat&logo=moodle&logoColor=white)
![License](https://img.shields.io/badge/License-GPLv3-blue?style=flat)
![Status](https://img.shields.io/badge/Status-Stable-green?style=flat)
[![Latest Release](https://img.shields.io/github/v/release/jeanlucio/moodle-filter_playerhud?style=flat)](https://github.com/jeanlucio/moodle-filter_playerhud/releases)
[![PlayerGames Ecosystem](https://img.shields.io/badge/PlayerGames-Ecosystem-6f42c1?style=flat&logo=gamepad&logoColor=white)](https://jeanlucio.github.io/playergames/)
![Role](https://img.shields.io/badge/Role-Content_Integration-0d6efd?style=flat)
[![Author](https://img.shields.io/badge/by-Jean_Lucio-6f42c1?style=flat)](https://marketplace.moodle.com/user/984)

[![Moodle Plugin CI](https://github.com/jeanlucio/moodle-filter_playerhud/actions/workflows/ci.yml/badge.svg)](https://github.com/jeanlucio/moodle-filter_playerhud/actions/workflows/ci.yml)
[![MDL Shield](https://img.shields.io/endpoint?url=https%3A%2F%2Fmdlshield.com%2Fapi%2Fbadge%2Ffilter_playerhud)](https://mdlshield.com/plugins/filter_playerhud)
[![Last Commit](https://img.shields.io/github/last-commit/jeanlucio/moodle-filter_playerhud?style=flat)](https://github.com/jeanlucio/moodle-filter_playerhud/commits)
[![Open Issues](https://img.shields.io/github/issues/jeanlucio/moodle-filter_playerhud?style=flat)](https://github.com/jeanlucio/moodle-filter_playerhud/issues)

[English](#english) | [Português](#português)

---

## English

The **PlayerHUD Filter** is a required companion plugin for the [PlayerHUD Block](https://github.com/jeanlucio/moodle-block_playerhud). It enables the insertion of collectible item drops, trade offers, and the compact HUD widget directly inside Moodle course content using shortcodes.

📚 **[Full documentation](https://jeanlucio.github.io/moodle-filter_playerhud/)** — features, shortcode syntax reference, the PlayerGames ecosystem, security details, and the full test suite breakdown.

🎬 **[Video walkthrough (YouTube)](https://youtu.be/GQzy9Ewi-mM?t=120)** — PlayerHUD suite overview starting at the Filter chapter ([also in Portuguese](https://youtu.be/QDVmGMYfBH0?t=132)).

### 📦 Requirements

| Component | Version |
|-----------|---------|
| Moodle    | 4.5+    |
| PHP       | 8.1+    |
| Required dependency | [PlayerHUD Block](https://github.com/jeanlucio/moodle-block_playerhud) |

### 🛠️ Installation & Configuration

1. Install the **PlayerHUD Block** first — the filter depends on it and will not install without it.
2. Download the `.zip` file or clone this repository.
3. Extract the folder into your Moodle `filter/` directory.
4. Rename the folder to `playerhud` (if necessary).
   Final path:
   `your-moodle/filter/playerhud/`
5. Visit **Site administration > Notifications** to complete installation.

The filter enables itself automatically once installed — no extra step needed. If shortcodes
show up as literal text on your site, check that it was not manually disabled in
**Site administration > Plugins > Filters > Manage filters**.

See the [Usage](https://jeanlucio.github.io/moodle-filter_playerhud/#usage) section of the full
documentation for the shortcode syntax reference.

### 🆘 Support

Found a bug or have a question? Open an issue on the
[issue tracker](https://github.com/jeanlucio/moodle-filter_playerhud/issues).
For general questions or ideas, use [GitHub Discussions](https://github.com/jeanlucio/moodle-filter_playerhud/discussions).

### 📄 License

This project is licensed under the **GNU General Public License v3 (GPLv3)**.

**Copyright:** 2026 Jean Lúcio

### 👤 Maintainer

Maintained by [Jean Lúcio](https://github.com/jeanlucio).

[⬆️ Back to top](#english)

---

## Português

O **Filtro PlayerHUD** é um plugin complementar obrigatório do [Bloco PlayerHUD](https://github.com/jeanlucio/moodle-block_playerhud). Ele permite inserir drops de itens colecionáveis, ofertas de troca e o widget compacto do HUD diretamente no conteúdo do curso Moodle por meio de shortcodes.

📚 **[Documentação completa](https://jeanlucio.github.io/moodle-filter_playerhud/pt.html)** — funcionalidades, referência da sintaxe de shortcode, o ecossistema PlayerGames, detalhes de segurança, e o detalhamento completo da suíte de testes.

🎬 **[Vídeo demonstrativo (YouTube)](https://youtu.be/QDVmGMYfBH0?t=132)** — visão geral da suíte PlayerHUD a partir do capítulo do Filtro ([também em inglês](https://youtu.be/GQzy9Ewi-mM?t=120)).

### 📦 Requisitos

| Componente | Versão |
|------------|--------|
| Moodle     | 4.5+   |
| PHP        | 8.1+   |
| Dependência obrigatória | [Bloco PlayerHUD](https://github.com/jeanlucio/moodle-block_playerhud) |

### 🛠️ Instalação e Configuração

1. Instale o **Bloco PlayerHUD** primeiro — o filtro depende dele e não será instalado sem ele.
2. Baixe o arquivo `.zip` ou clone este repositório.
3. Extraia a pasta para o diretório `filter/` do seu Moodle.
4. Renomeie para `playerhud` (se necessário).
   Caminho final:
   `seu-moodle/filter/playerhud/`
5. Acesse **Administração do site > Notificações** para concluir a instalação.

O filtro se habilita automaticamente após a instalação — nenhum passo extra é necessário. Se os
shortcodes aparecerem como texto literal no seu site, confira se ele não foi desabilitado
manualmente em **Administração do site > Plugins > Filtros > Gerenciar filtros**.

Veja a seção [Como Usar](https://jeanlucio.github.io/moodle-filter_playerhud/pt.html#usage) da
documentação completa para a referência de sintaxe dos shortcodes.

### 🆘 Suporte

Encontrou um bug ou tem alguma dúvida? Abra uma issue no
[rastreador de issues](https://github.com/jeanlucio/moodle-filter_playerhud/issues).
Para perguntas gerais ou ideias, use as [Discussions do GitHub](https://github.com/jeanlucio/moodle-filter_playerhud/discussions).

### 📄 Licença

Este projeto é licenciado sob a **GNU General Public License v3 (GPLv3)**.

**Copyright:** 2026 Jean Lúcio

### 👤 Mantenedor

Mantido por [Jean Lúcio](https://github.com/jeanlucio).

[⬆️ Voltar ao topo](#português)
