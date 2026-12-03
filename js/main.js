(() => {
  'use strict';

  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* Cabeçalho: linha inferior ao fazer scroll
     ======================================================================== */
  const header = $('#header');
  const updateHeader = () => header.classList.toggle('is-scrolled', window.scrollY > 8);
  window.addEventListener('scroll', updateHeader, { passive: true });
  updateHeader();

  /* Tema escuro (padrão) / claro, escolhido pelo visitante
     ======================================================================== */
  const root = document.documentElement;
  const themeToggle = $('#theme-toggle');
  const themeColor = $('meta[name="theme-color"]');

  const applyTheme = (theme) => {
    root.dataset.theme = theme;
    themeColor.content = theme === 'light' ? '#f6f4ef' : '#0f1012';
    themeToggle.setAttribute('aria-label', theme === 'light' ? 'Mudar para tema escuro' : 'Mudar para tema claro');
  };

  applyTheme(root.dataset.theme === 'light' ? 'light' : 'dark');
  themeToggle.addEventListener('click', () => {
    const next = root.dataset.theme === 'light' ? 'dark' : 'light';
    applyTheme(next);
    try {
      localStorage.setItem('theme', next);
    } catch {
      // Sem armazenamento disponível: o tema muda apenas nesta visita
    }
  });

  /* Menu móvel
     ======================================================================== */
  const menuToggle = $('#menu-toggle');
  const mobileNav = $('#mobile-nav');

  const setMenuOpen = (open) => {
    menuToggle.setAttribute('aria-expanded', String(open));
    menuToggle.setAttribute('aria-label', open ? 'Fechar menu' : 'Abrir menu');
    mobileNav.classList.toggle('is-open', open);
  };

  menuToggle.addEventListener('click', () => {
    setMenuOpen(menuToggle.getAttribute('aria-expanded') !== 'true');
  });
  $$('a', mobileNav).forEach((link) => link.addEventListener('click', () => setMenuOpen(false)));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && mobileNav.classList.contains('is-open')) {
      setMenuOpen(false);
      menuToggle.focus();
    }
  });

  /* Ligação activa na navegação, conforme a secção visível
     ======================================================================== */
  // Só as ligações internas (#secção); nas páginas de serviço apontam para /#secção
  const navLinks = $$('.nav a').filter((link) => link.getAttribute('href').startsWith('#'));
  if ('IntersectionObserver' in window) {
    const sectionObserver = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        navLinks.forEach((link) => {
          link.classList.toggle('is-active', link.getAttribute('href') === `#${entry.target.id}`);
        });
      });
    }, { rootMargin: '-45% 0px -50% 0px' });
    navLinks.forEach((link) => {
      const section = $(link.getAttribute('href'));
      if (section) sectionObserver.observe(section);
    });
  }

  /* Entrada suave dos elementos ao fazer scroll
     ======================================================================== */
  const reveals = $$('.reveal');
  if (reducedMotion || !('IntersectionObserver' in window)) {
    reveals.forEach((element) => element.classList.add('is-in'));
  } else {
    const revealObserver = new IntersectionObserver((entries, observer) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-in');
        observer.unobserve(entry.target);
      });
    }, { rootMargin: '0px 0px -8% 0px' });
    reveals.forEach((element) => revealObserver.observe(element));

    // Salvaguarda para scroll muito rápido: revela tudo o que já está acima do fundo do ecrã
    let pending = false;
    const revealPassed = () => {
      pending = false;
      const remaining = reveals.filter((element) => !element.classList.contains('is-in'));
      remaining.forEach((element) => {
        if (element.getBoundingClientRect().top < window.innerHeight) {
          element.classList.add('is-in');
          revealObserver.unobserve(element);
        }
      });
      if (remaining.length === 0) window.removeEventListener('scroll', onScroll);
    };
    const onScroll = () => {
      if (pending) return;
      pending = true;
      requestAnimationFrame(revealPassed);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
  }

  /* Currículo: janela de visualização em ecrãs largos com leitor de PDF;
     nos restantes casos a ligação abre o PDF num separador novo
     ======================================================================== */
  const cvDialog = $('#cv-dialog');
  const cvFrame = $('#cv-frame');
  const wideScreen = window.matchMedia('(min-width: 768px)');
  const canShowPdfInline = () => wideScreen.matches
    && navigator.pdfViewerEnabled !== false
    && typeof cvDialog.showModal === 'function';

  // A mesma janela mostra o currículo ou o portfólio: título, PDF e botão de descarga seguem a ligação clicada
  const cvTitle = $('#cv-dialog-title');
  const cvDownload = $('#cv-dialog-download');
  if (cvDialog) $$('[data-cv-view]').forEach((link) => {
    link.addEventListener('click', (event) => {
      if (!canShowPdfInline()) return;
      event.preventDefault();
      const href = link.getAttribute('href');
      const title = link.dataset.pdfTitle || 'Currículo — Wilson Vicente';
      if (cvFrame.dataset.pdf !== href) {
        cvFrame.dataset.pdf = href;
        cvFrame.src = `${href}#view=FitH`;
        cvFrame.title = `${title} (PDF)`;
      }
      if (cvTitle) cvTitle.textContent = title;
      if (cvDownload) {
        cvDownload.href = href;
        cvDownload.setAttribute('download', href.split('/').pop());
      }
      cvDialog.showModal();
    });
  });
  if (cvDialog) {
    $('#cv-dialog-close').addEventListener('click', () => cvDialog.close());
    cvDialog.addEventListener('click', (event) => {
      if (event.target === cvDialog) cvDialog.close();
    });
  }

  /* Filtro do portfólio
     ======================================================================== */
  const filters = $$('.filter');
  const projects = $$('.project');

  filters.forEach((filter) => {
    filter.addEventListener('click', () => {
      const category = filter.dataset.filter;
      filters.forEach((other) => other.setAttribute('aria-pressed', String(other === filter)));
      projects.forEach((project) => {
        project.hidden = category !== 'Todos' && project.dataset.category !== category;
        project.classList.add('is-in');
      });
    });
  });

  /* Clientes: faixa contínua de logótipos
     Repete o conjunto de logótipos até cobrir o ecrã e avança exactamente
     a largura de um conjunto, para o ciclo não ter saltos.
     ======================================================================== */
  const marquee = $('[data-marquee]');
  const marqueeToggle = $('[data-marquee-toggle]');

  if (marquee && !reducedMotion) {
    const track = $('.marquee-track', marquee);
    const template = $('.logo-set[aria-hidden="true"]', track);
    const pixelsPerSecond = 40;

    const fillMarquee = () => {
      const setWidth = template.getBoundingClientRect().width;
      if (!setWidth) return;
      const needed = Math.ceil(marquee.clientWidth / setWidth) + 1;
      let sets = $$('.logo-set', track);
      while (sets.length < needed) {
        track.append(template.cloneNode(true));
        sets = $$('.logo-set', track);
      }
      track.style.setProperty('--marquee-shift', `-${setWidth}px`);
      track.style.setProperty('--marquee-duration', `${(setWidth / pixelsPerSecond).toFixed(1)}s`);
    };

    let resizeTimer;
    window.addEventListener('resize', () => {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(fillMarquee, 150);
    });
    fillMarquee();

    marqueeToggle.addEventListener('click', () => {
      const paused = marqueeToggle.getAttribute('aria-pressed') !== 'true';
      marqueeToggle.setAttribute('aria-pressed', String(paused));
      $('span', marqueeToggle).textContent = paused ? 'Retomar animação' : 'Pausar animação';
      marquee.classList.toggle('is-paused', paused);
    });
  }

  /* Perguntas frequentes: só uma aberta de cada vez
     (o atributo name dos <details> já o faz nos browsers recentes)
     ======================================================================== */
  const faqItems = $$('.faq-item');
  faqItems.forEach((item) => {
    item.addEventListener('toggle', () => {
      if (!item.open) return;
      faqItems.forEach((other) => {
        if (other !== item) other.open = false;
      });
    });
  });

  /* Avisos
     ======================================================================== */
  const toasts = $('#toasts');
  const TOAST_DURATION = 6000;

  const closeToast = (toast) => {
    if (toast.classList.contains('is-closing')) return;
    toast.classList.add('is-closing');
    setTimeout(() => toast.remove(), 200);
  };

  const showToast = ({ title, description, error = false }) => {
    toasts.replaceChildren();

    const toast = document.createElement('div');
    toast.className = `toast${error ? ' toast--error' : ''}`;
    toast.setAttribute('role', error ? 'alert' : 'status');
    toast.innerHTML = `
      <svg class="icon" aria-hidden="true"><use href="#i-${error ? 'alert-circle' : 'check-circle-2'}"></use></svg>
      <div class="toast-copy"><div class="toast-title"></div><div class="toast-desc"></div></div>
      <button type="button" class="toast-close" aria-label="Fechar aviso">
        <svg class="icon icon-sm" aria-hidden="true"><use href="#i-x"></use></svg>
      </button>`;
    $('.toast-title', toast).textContent = title;
    $('.toast-desc', toast).textContent = description;
    $('.toast-close', toast).addEventListener('click', () => closeToast(toast));
    toasts.append(toast);

    let timer = setTimeout(() => closeToast(toast), TOAST_DURATION);
    toast.addEventListener('mouseenter', () => clearTimeout(timer));
    toast.addEventListener('mouseleave', () => {
      timer = setTimeout(() => closeToast(toast), TOAST_DURATION);
    });
  };

  /* Formulário de contacto
     Envia para api/contacto.php, que entrega a mensagem pelo Resend em
     wilson.vicente@wilsonvicente.com (a chave da API fica só no servidor).
     ======================================================================== */
  const form = $('#contact-form');
  const submit = $('#contact-submit');
  const submitIdle = $('#submit-idle');
  const submitBusy = $('#submit-busy');
  const CONTACT_ENDPOINT = 'api/contacto.php';
  const startedAt = Date.now();

  const setSubmitting = (busy) => {
    submit.disabled = busy;
    submitIdle.hidden = busy;
    submitBusy.hidden = !busy;
  };

  const FIELD_ERRORS = {
    name: 'Indique o seu nome.',
    email: 'Verifique o endereço de email.',
    phone: 'Verifique o número de telefone.',
    service: 'Escolha o tipo de projecto.',
    message: 'Escreva uma mensagem com pelo menos 10 caracteres.',
  };

  if (form) form.addEventListener('submit', async (event) => {
    event.preventDefault();
    setSubmitting(true);

    const data = new FormData(form);
    const payload = {
      name: data.get('name').trim(),
      email: data.get('email').trim(),
      phone: data.get('phone').trim(),
      service: data.get('service'),
      message: data.get('message').trim(),
      website: data.get('website') || '',
      started: startedAt,
    };

    try {
      const response = await fetch(CONTACT_ENDPOINT, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload),
      });
      const result = await response.json().catch(() => ({}));

      if (response.ok && result.ok) {
        showToast({
          title: 'Mensagem enviada com sucesso!',
          description: 'Obrigado pelo contacto. Enviei-lhe uma confirmação por email e respondo em breve.',
        });
        form.reset();
        if (typeof window.gtag === 'function') {
          window.gtag('event', 'generate_lead', { form_name: 'contacto', project_type: payload.service });
        }
      } else if (response.status === 422 && Array.isArray(result.fields)) {
        const first = result.fields[0];
        showToast({
          title: 'Verifique o formulário',
          description: result.fields.map((f) => FIELD_ERRORS[f]).filter(Boolean).join(' '),
          error: true,
        });
        const field = form.elements[first];
        if (field) field.focus();
      } else if (response.status === 429) {
        showToast({
          title: 'Demasiados envios seguidos',
          description: 'Aguarde alguns minutos ou fale comigo pelo WhatsApp: +244 951 548 552.',
          error: true,
        });
      } else {
        throw new Error(`contacto: ${response.status}`);
      }
    } catch {
      showToast({
        title: 'Não foi possível enviar a mensagem',
        description: 'Por favor, tente pelo WhatsApp: +244 951 548 552.',
        error: true,
      });
    }

    setSubmitting(false);
  });

  /* Ano do rodapé
     ======================================================================== */
  const year = $('#year');
  if (year) year.textContent = new Date().getFullYear();
})();
