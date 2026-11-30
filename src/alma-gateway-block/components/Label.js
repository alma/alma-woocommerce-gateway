export const Label = (props) => {
    const {components, title, logoUrl} = props;
    const {PaymentMethodLabel} = components;
    const icon = <img src={logoUrl} alt="Alma" style={{width: 'auto', height: '2em', margin: '-0.5em 0'}}/>;
    const text = <div> {title} </div>;

    return (
        <span className="alma-paymentMethodLabel">
            <PaymentMethodLabel text={text} icon={icon}/>
        </span>
    );
};
