<ul class="formData">
    <?php foreach ( $data->formData as $field ) : ?>
        <?php $label = isset( $field->label ) ? $field->label : __( 'No Label', 'brizy' ); ?>
        <?php $type  = isset( $field->type ) ? $field->type : 'Text'; ?>
        <li>
            <label for="<?php echo esc_attr($field->name); ?>">
                <?php echo esc_html( strip_tags( $label ) ); ?>
            </label>:
            <?php if ( $type == 'FileUpload' ): ?>
                <span id="<?php echo esc_attr($field->name); ?>">
                    <?php foreach ( array_filter( array_map( 'trim', explode( ',', $field->value ) ) ) as $url ) : ?>
                        <a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html( $url ); ?>
                        </a>
                    <?php endforeach; ?>
                </span>
            <?php else: ?>
                <span id="<?php echo esc_attr($field->name); ?>" class="formData-<?php echo strtolower( esc_attr( $type ) ); ?>">
                    <?php echo wp_kses( $field->value, array( 'br' => array() ) ); ?>
                </span>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
<style>
    .formData {
        margin: 0;
    }

    .formData label {
        font-weight: bold;
    }

    .formData span {
        vertical-align: middle;
    }

    .formData .formData-paragraph {
        display: block;
        height: auto;
        max-height: 100px;
        overflow: auto;
        padding-left: 10px;
        padding-top: 5px;
        padding-bottom: 10px;
    }
</style>