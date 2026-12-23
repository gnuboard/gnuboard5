<?php
if (!defined('_GNUBOARD_')) exit;
?>
<!DOCTYPE html>
	<head>
		<meta name="robots" content="NOINDEX, NOFOLLOW">
		<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=yes">
		<title>소셜 로그인 - <?php echo $provider; ?></title>
	</head>
	<body>
        <table width="100%" border="0">
          <tr>
            <td align="center" height="190px" valign="middle"><img src="<?php echo $img_url;?>loading_icon.gif" /></td>
          </tr>
          <tr>
            <td align="center"><br /><h3>Loading...</h3><br /></td> 
          </tr>
          <tr>
            <td align="center"><b><?php echo ucfirst( strtolower( strip_tags( $provider ) ) ) ; ?></b> 에 연결중입니다. 잠시만 기다려주세요.</td> 
          </tr> 
        </table>

        <?php if( (defined('G5_SOCIAL_IS_LOADING') && G5_SOCIAL_IS_LOADING ) || (G5_SOCIAL_USE_POPUP && empty($login_action_url)) ){ ?>
        <script>
            window.location.href = window.location.href + "&redirect_to_idp=1";
        </script>
        <?php } else { ?>
		<form name="loginform" method="post" action="<?php echo htmlspecialchars((string) $login_action_url, ENT_QUOTES, 'UTF-8'); ?>">
			<?php // 요청에서 온 값이므로 속성 값으로 인코딩해 출력한다. ?>
			<input type="hidden" id="url" name="url" value="<?php echo htmlspecialchars(stripslashes((string) $url), ENT_QUOTES, 'UTF-8'); ?>">
			<input type="hidden" id="provider" name="provider" value="<?php echo htmlspecialchars(stripslashes((string) $provider), ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" id="mb_id" name="mb_id" value="<?php echo htmlspecialchars(stripslashes((string) $mb_id), ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" id="mb_password" name="mb_password" value="<?php echo htmlspecialchars(stripslashes((string) $mb_password), ENT_QUOTES, 'UTF-8'); ?>">
		</form>
		<script>
			function init()
			{
				<?php
					if( $use_popup == 1 || ! $use_popup ){
						?>
							if( window.opener )
							{
								window.opener.name = "social_login";
                                document.loginform.target = window.opener.name;
                                document.loginform.submit();
								window.close();
							}
							else
							{
								document.loginform.submit();
							}
						<?php
					}
					elseif( $use_popup == 2 ){
						?>
							document.loginform.submit();
						<?php
					}
				?>
			}
            init();
		</script>
        <?php } //end if ?>
	</body>
</html>
<?php
die();