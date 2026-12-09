<script type="text/javascript">
    $(document).ready(function(){

        //click event on a tag for Whatsapp
        $('.cp-whatsapp').on("click",function(){
         
          var number =  $(this).attr("data-number");
          var message =  $(this).attr("data-message");
          
          //checking for device type
          if( /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
              // redirect link for mobile WhatsApp chat awc
              window.open('https://wa.me/'+number+'/?text='+message, '-blank');  
          }
          else{
              // redirect link for WhatsApp chat in website
              window.open('https://web.WhatsApp.com/send?phone='+number+'&text='+message, '-blank'); 
          }
        })

        // chat widget open/close duration
        $('cp-style1').launchBtn( { openDuration: 400, closeDuration: 300 } );

        const chatForm = document.querySelector('.ai-support-chat__form');
        if (chatForm) {
            const input = chatForm.querySelector('textarea');
            const sendButton = chatForm.querySelector('button[type="submit"]');
            const messagesElement = document.querySelector('.ai-support-chat__messages');
            const resetButton = document.querySelector('.ai-support-chat__reset');
            const greeting = messagesElement.querySelector('[data-greeting]');
            const history = [];

            const addMessage = (role, content) => {
                const message = document.createElement('div');
                message.className = 'ai-support-chat__message ai-support-chat__message--' + role;
                message.textContent = content;
                messagesElement.appendChild(message);
                messagesElement.scrollTop = messagesElement.scrollHeight;
                return message;
            };

            resetButton.addEventListener('click', () => {
                history.length = 0;
                messagesElement.replaceChildren(greeting);
            });

            chatForm.addEventListener('submit', async (event) => {
                event.preventDefault();

                const content = input.value.trim();
                if (!content || sendButton.disabled) {
                    return;
                }

                const previousMessages = history.slice(-8);
                addMessage('user', content);
                history.push({ role: 'user', content });
                input.value = '';
                sendButton.disabled = true;
                const pendingMessage = addMessage('assistant', 'Thinking...');

                try {
                    const response = await fetch(chatForm.dataset.endpoint, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        },
                        body: JSON.stringify({
                            message: content,
                            history: previousMessages
                        })
                    });
                    const result = await response.json().catch(() => ({}));
                    pendingMessage.remove();

                    if (!response.ok || typeof result.reply !== 'string' || !result.reply.trim()) {
                        throw new Error(result.message || 'The assistant could not reply. Please try again.');
                    }

                    history.push({ role: 'assistant', content: result.reply });
                    if (history.length > 8) {
                        history.splice(0, history.length - 8);
                    }
                    addMessage('assistant', result.reply);
                } catch (error) {
                    pendingMessage.remove();
                    addMessage('error', error.message || 'The assistant is unavailable. Please try again or contact support.');
                } finally {
                    sendButton.disabled = false;
                    input.focus();
                }
            });
        }
    });

    // chat panel open/close function
    (function($) {
      
        'use strict';

        $.fn.launchBtn = function(options) {

            var mainBtn, panel, clicks, settings, launchPanelAnim, closePanelAnim, openPanel, boxClick;

            mainBtn = $(".cp-button");
            panel = $(".cp-panel");
            clicks = 0;

            //default settings
            settings = $.extend({
              openDuration: 600,
              closeDuration: 200,
              rotate: true
            }, options);

            //Open panel animation
            launchPanelAnim = function() {
              panel.animate({
                opacity: "toggle",
                height: "toggle"
              }, settings.openDuration);
            };

            //Close panel animation
            closePanelAnim = function() {
                panel.animate({
                  opacity: "hide",
                  height: "hide"
                }, settings.closeDuration);
            };

            //Open panel and rotate icon
            openPanel = function(e) {
              if (clicks === 0) {
                  if (settings.rotate) {
                      $(this).removeClass('rotateBackward').toggleClass('rotateForward');

                      $(".cp-list").addClass('animated zoomIn');     
                  }

                  launchPanelAnim();
                  clicks++;
              } 
              else {
                  if (settings.rotate) {
                      $(this).removeClass('rotateForward').toggleClass('rotateBackward');

                      $(".cp-list").removeClass('animated zoomIn');
                  }

                closePanelAnim();
                clicks--;
              }

              e.preventDefault();
              return false;
          };

          //Allow clicking in panel
          boxClick = function(e) {
            e.stopPropagation();
          };

          //Main button click
          mainBtn.on('click', openPanel);

          //Prevent closing panel when clicking inside
          panel.click(boxClick);

          //Click away closes panel when clicked in document
          $(document).click(function() {

        			closePanelAnim();

        			if (clicks === 1) {
        				mainBtn.removeClass('rotateForward').toggleClass('rotateBackward');
        			}
        			clicks = 0;
          });
        };
    }(jQuery));
</script>