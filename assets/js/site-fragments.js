( function () {
	const desktopWidth = 1200;
	const header = document.querySelector( '.libresign-site-header-fragment' );

	if ( header ) {
		const bar = header.querySelector( '[data-libresign-header]' );
		const spacer = header.querySelector( '.libresign-site-header-fragment__spacer' );
		const menuToggle = header.querySelector( '[data-libresign-header-toggle]' );
		const navigation = header.querySelector( '#main-navigation' );
		const dropdownToggles = Array.from( header.querySelectorAll( '[data-libresign-dropdown-toggle]' ) );
		const skipLink = header.querySelector( '.skip-to-content' );

		const dropdownOf = ( dropdownToggle ) => {
			const dropdownId = dropdownToggle.getAttribute( 'aria-controls' );

			return dropdownId ? header.querySelector( '#' + CSS.escape( dropdownId ) ) : null;
		};

		const updateOffset = () => {
			if ( ! bar || ! spacer ) {
				return;
			}

			const height = bar.offsetHeight || 76;
			header.style.setProperty( '--header-offset', height + 'px' );
			spacer.style.height = height + 'px';
		};

		const openDropdown = ( openedToggle = null ) => {
			dropdownToggles.forEach( ( dropdownToggle ) => {
				const isOpen = dropdownToggle === openedToggle;
				const dropdown = dropdownOf( dropdownToggle );

				dropdownToggle.classList.toggle( 'show', isOpen );
				dropdownToggle.setAttribute( 'aria-expanded', isOpen ? 'true' : 'false' );

				if ( dropdown ) {
					dropdown.classList.toggle( 'show', isOpen );
					dropdown.hidden = ! isOpen;
				}
			} );
		};

		const setMenuOpen = ( isOpen ) => {
			if ( ! menuToggle || ! navigation ) {
				return;
			}

			menuToggle.setAttribute( 'aria-expanded', isOpen ? 'true' : 'false' );
			menuToggle.classList.toggle( 'is-open', isOpen );
			navigation.classList.toggle( 'show', isOpen );
			navigation.hidden = ! isOpen;

			if ( ! isOpen ) {
				openDropdown();
			}
		};

		const updateLayout = () => {
			updateOffset();

			if ( ! navigation ) {
				return;
			}

			if ( window.innerWidth >= desktopWidth ) {
				navigation.hidden = false;
				navigation.classList.remove( 'show' );
				menuToggle?.setAttribute( 'aria-expanded', 'false' );
				menuToggle?.classList.remove( 'is-open' );

				return;
			}

			const isOpen = menuToggle?.getAttribute( 'aria-expanded' ) === 'true';
			navigation.hidden = ! isOpen;

			if ( ! isOpen ) {
				navigation.classList.remove( 'show' );
			}
		};

		dropdownToggles.forEach( ( dropdownToggle ) => {
			const dropdown = dropdownOf( dropdownToggle );

			if ( dropdown ) {
				dropdown.hidden = true;
			}

			dropdownToggle.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				openDropdown( dropdownToggle.classList.contains( 'show' ) ? null : dropdownToggle );
			} );
		} );

		menuToggle?.addEventListener( 'click', () => {
			setMenuOpen( menuToggle.getAttribute( 'aria-expanded' ) !== 'true' );
		} );

		skipLink?.addEventListener( 'click', ( event ) => {
			const href = skipLink.getAttribute( 'href' ) || '';
			const linkedTarget = href.length > 1 && href.startsWith( '#' ) ? document.getElementById( href.slice( 1 ) ) : null;
			const target = linkedTarget || document.querySelector( '#main-content, #wp--skip-link--target, main' );

			if ( ! target ) {
				return;
			}

			event.preventDefault();

			if ( ! target.hasAttribute( 'tabindex' ) ) {
				target.setAttribute( 'tabindex', '-1' );
			}

			target.focus( { preventScroll: false } );
			target.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		} );

		document.addEventListener( 'click', ( event ) => {
			if ( ! header.contains( event.target ) ) {
				openDropdown();
			}
		} );

		document.addEventListener( 'keydown', ( event ) => {
			if ( 'Escape' !== event.key ) {
				return;
			}

			openDropdown();
			setMenuOpen( false );
			menuToggle?.focus();
		} );

		if ( bar && 'ResizeObserver' in window ) {
			new ResizeObserver( updateOffset ).observe( bar );
		}

		window.addEventListener( 'resize', updateLayout );
		window.addEventListener( 'load', updateOffset );
		updateLayout();
	}

	const backToTop = document.querySelector( '#back-to-top' );
	const contactButton = document.querySelector( '#footer-contact' );

	const showFloatingButtons = () => {
		const isScrolled = ( document.documentElement.scrollTop || document.body.scrollTop ) > 50;

		if ( backToTop ) {
			backToTop.classList.toggle( 'visible', isScrolled );
			backToTop.setAttribute( 'aria-hidden', isScrolled ? 'false' : 'true' );

			if ( isScrolled ) {
				backToTop.removeAttribute( 'tabindex' );
			} else {
				backToTop.setAttribute( 'tabindex', '-1' );
			}
		}

		if ( contactButton ) {
			contactButton.classList.toggle( 'visible', isScrolled );
			contactButton.setAttribute( 'aria-hidden', isScrolled ? 'false' : 'true' );
			contactButton.setAttribute( 'tabindex', isScrolled ? '0' : '-1' );
		}
	};

	let scrollTimeout;
	window.addEventListener( 'scroll', () => {
		clearTimeout( scrollTimeout );
		scrollTimeout = setTimeout( showFloatingButtons, 10 );
	} );

	const isActivationKey = ( event ) => 'Enter' === event.key || ' ' === event.key;

	if ( backToTop ) {
		const scrollToTop = ( event ) => {
			event.preventDefault();
			window.scrollTo( { top: 0, left: 0, behavior: 'smooth' } );
		};

		backToTop.addEventListener( 'click', scrollToTop );
		backToTop.addEventListener( 'keydown', ( event ) => {
			if ( isActivationKey( event ) ) {
				scrollToTop( event );
			}
		} );
	}

	if ( contactButton ) {
		const openContact = () => {
			const configuredUrl = contactButton.getAttribute( 'data-contact-url' );
			if ( ! configuredUrl ) {
				return;
			}

			const contactUrl = new URL( configuredUrl, window.location.href );
			if ( 'https:' === contactUrl.protocol || 'http:' === contactUrl.protocol ) {
				window.location.href = contactUrl.href;
			}
		};

		contactButton.addEventListener( 'click', openContact );
		contactButton.addEventListener( 'keydown', ( event ) => {
			if ( isActivationKey( event ) ) {
				event.preventDefault();
				openContact();
			}
		} );
	}

	showFloatingButtons();
} )();
