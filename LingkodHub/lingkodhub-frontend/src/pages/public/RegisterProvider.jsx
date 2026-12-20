import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import RegisterShell from '../../components/register/RegisterShell';
import RegisterResult from '../../components/register/RegisterResult';
import { focusFirstError } from '../../utils/forms';
import { useBarangays } from '../../hooks/useBarangays';
import { DAVAO_CITY, DAVAO_PROVINCE, DEFAULT_POSTAL_CODE, isPostalCode } from '../../data/davaoCity';
import { idTypes } from '../../data/servicesData';
import SelfieCapture from '../../components/provider/SelfieCapture';
import { useServiceCategories } from '../../hooks/useServiceCategories';
import { usePlatform } from '../../hooks/usePlatform';
import api, { getErrorMessage } from '../../api/client';
import { useAuth } from '../../hooks/useAuth';
import MarketplaceLayout from '../../layouts/MarketplaceLayout';
import { isQuote, peso, priceRange, priceSuffix } from '../../utils/providers';
import './RegisterProvider.css';

// Server field name -> [form error key, step it is on]. "services.*" errors go to "services".
const SERVER_FIELDS = {
  first_name: ['firstName', 1],
  last_name: ['lastName', 1],
  email: ['email', 1],
  phone: ['mobileNumber', 1],
  password: ['password', 1],
  business_name: ['businessName', 2],
  business_description: ['businessDescription', 2],
  business_phone: ['businessContactNumber', 2],
  experience_years: ['yearsOfExperience', 2],
  house_no: ['houseNo', 2],
  street: ['street', 2],
  barangay: ['barangay', 2],
  postal_code: ['postalCode', 2],
  services: ['services', 3],
  id_type: ['idType', 4],
  id_front: ['idFrontImage', 4],
  id_back: ['idBackImage', 4],
  selfie: ['selfie', 5],
  logo: ['submit', 6],
  profile_photo: ['submit', 6],
  introduction: ['shortIntroduction', 6],
  terms_accepted: ['termsAccepted', 6],
  id_check_consent: ['idCheckConsent', 6],
};

// The steps listed in the side panel.
const PROVIDER_STEPS = [
  { label: 'Account', hint: 'Your name and login' },
  { label: 'Business', hint: 'Business details and address' },
  { label: 'Services and prices', hint: 'What you offer and charge' },
  { label: 'Government ID', hint: 'Front and back photos' },
  { label: 'Selfie with ID', hint: 'So an admin can match you' },
  { label: 'Review and submit', hint: 'Check, then send for review' },
];

/**
 * The provider application. With `upgrade`, a signed-in resident adds a business to their account:
 * the account step is skipped (they already have one) and the rest is the same, reviewed by an admin.
 */
const RegisterProvider = ({ upgrade = false }) => {
  const navigate = useNavigate();
  const { user, updateUser } = useAuth();
  const firstStep = upgrade ? 2 : 1;
  const Frame = upgrade ? MarketplaceLayout : undefined;
  const platform = usePlatform();
  const barangays = useBarangays();

  // Services come from the database so the IDs sent back match real services.
  // Reshaped to the fields this page already uses (ids are strings: they are object keys).
  const { categories, loading: servicesLoading, error: servicesError } = useServiceCategories();
  const serviceCategories = categories.map((category) => ({
    id: category.slug,
    name: category.name,
    icon: category.icon,
    color: category.color,
    services: category.services.map((service) => ({
      id: String(service.id),
      name: service.name,
      // Quoted repairs: the provider sets an inspection fee (suggested: the middle of its range, to the nearest ₱10).
      defaultPrice: isQuote(service)
        ? Math.round((service.inspectionMinPrice + service.inspectionMaxPrice) / 20) * 10
        : service.basePrice,
      minimumPrice: service.minPrice,
      maximumPrice: service.maxPrice,
      pricing: service.pricing,
      minPrice: service.minPrice,
      maxPrice: service.maxPrice,
      inspectionMinPrice: service.inspectionMinPrice,
      inspectionMaxPrice: service.inspectionMaxPrice,
      averagePrice: service.averagePrice,
      estimatedDuration: service.estimatedDuration,
      description: service.description,
      priceUnit: service.priceUnit,
    })),
  }));
  const [currentStep, setCurrentStep] = useState(firstStep);
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);
  const [loading, setLoading] = useState(false);
  const [errors, setErrors] = useState({});
  const [showSuccess, setShowSuccess] = useState(false);

  const [formData, setFormData] = useState({
    // Step 1: Account Information
    firstName: '',
    lastName: '',
    email: '',
    mobileNumber: '',
    password: '',
    confirmPassword: '',
    
    // Step 2: Business Information
    businessName: '',
    businessDescription: '',
    businessContactNumber: upgrade ? (user?.phone ?? '') : '',
    yearsOfExperience: '',
    houseNo: '',
    street: '',
    barangay: '',
    district: '',
    city: DAVAO_CITY,
    province: DAVAO_PROVINCE,
    postalCode: DEFAULT_POSTAL_CODE,
    
    // Step 3: Services
    selectedServices: {}, // { serviceId: { selected: true, price: 350 } }
    expandedCategories: {},
    
    // Step 4: Government ID (checked by an admin, not automatically)
    idType: '',
    idFrontImage: null,
    idFrontPreview: null,
    idBackImage: null,
    idBackPreview: null,
    
    // Step 5: Selfie holding the ID (an admin compares it with the ID)
    selfieImage: null,
    selfiePreview: null,
    
    // Step 6: Profile
    businessLogo: null,
    businessLogoPreview: null,
    profilePhoto: null,
    profilePhotoPreview: null,
    shortIntroduction: '',
    termsAccepted: false,
    idCheckConsent: false,
  });

  const handleChange = (e) => {
    const { name, value, type, checked } = e.target;
    
    if (name === 'barangay') {
      const selectedBarangay = barangays.find((b) => b.name === value);
      if (selectedBarangay) {
        setFormData(prev => ({
          ...prev,
          barangay: value,
          district: selectedBarangay.district,
        }));
      }
    } else {
      setFormData(prev => ({
        ...prev,
        [name]: type === 'checkbox' ? checked : value,
      }));
    }
    
    if (errors[name]) {
      setErrors(prev => ({ ...prev, [name]: '' }));
    }
  };

  const handleImageUpload = (e, fieldName, previewFieldName) => {
    const file = e.target.files[0];
    if (file) {
      if (file.size > 5000000) {
        setErrors(prev => ({
          ...prev,
          [fieldName]: 'File size must be less than 5MB',
        }));
        return;
      }
      
      const reader = new FileReader();
      reader.onloadend = () => {
        setFormData(prev => ({
          ...prev,
          [fieldName]: file,
          [previewFieldName]: reader.result,
        }));
        setErrors(prev => ({ ...prev, [fieldName]: '' }));
      };
      reader.readAsDataURL(file);
    }
  };

  const removeImage = (fieldName, previewFieldName) => {
    setFormData(prev => ({
      ...prev,
      [fieldName]: null,
      [previewFieldName]: null,
    }));
  };

  const toggleCategory = (categoryId) => {
    setFormData(prev => ({
      ...prev,
      expandedCategories: {
        ...prev.expandedCategories,
        [categoryId]: !prev.expandedCategories[categoryId],
      },
    }));
  };

  const toggleService = (serviceId) => {
    setFormData(prev => {
      const current = prev.selectedServices[serviceId];
      if (current?.selected) {
        const updated = { ...prev.selectedServices };
        delete updated[serviceId];
        return { ...prev, selectedServices: updated };
      } else {
        const service = serviceCategories
          .flatMap(c => c.services)
          .find(s => s.id === serviceId);
        return {
          ...prev,
          selectedServices: {
            ...prev.selectedServices,
            [serviceId]: {
              selected: true,
              price: service?.defaultPrice || 0,
            },
          },
        };
      }
    });
  };

  const updateServicePrice = (serviceId, price) => {
    setFormData(prev => ({
      ...prev,
      selectedServices: {
        ...prev.selectedServices,
        [serviceId]: {
          ...prev.selectedServices[serviceId],
          price: parseFloat(price) || 0,
        },
      },
    }));
  };

  // Validation functions
  const validateStep1 = () => {
    const newErrors = {};
    
    if (!formData.firstName.trim()) newErrors.firstName = 'First name is required';
    if (!formData.lastName.trim()) newErrors.lastName = 'Last name is required';
    
    if (!formData.email.trim()) {
      newErrors.email = 'Email is required';
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.email)) {
      newErrors.email = 'Please enter a valid email address';
    }
    
    if (!formData.mobileNumber.trim()) {
      newErrors.mobileNumber = 'Mobile number is required';
    } else if (!/^(\+63|0)[0-9]{10}$/.test(formData.mobileNumber.replace(/\s/g, ''))) {
      newErrors.mobileNumber = 'Please enter a valid Philippine mobile number';
    }
    
    if (!formData.password) {
      newErrors.password = 'Password is required';
    } else if (formData.password.length < 8) {
      newErrors.password = 'Password must be at least 8 characters';
    }
    
    if (!formData.confirmPassword) {
      newErrors.confirmPassword = 'Please confirm your password';
    } else if (formData.password !== formData.confirmPassword) {
      newErrors.confirmPassword = 'Passwords do not match';
    }
    
    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const validateStep2 = () => {
    const newErrors = {};
    
    if (!formData.businessName.trim()) newErrors.businessName = 'Business name is required';
    if (!formData.businessDescription.trim()) newErrors.businessDescription = 'Business description is required';
    if (!formData.businessContactNumber.trim()) newErrors.businessContactNumber = 'Business contact number is required';
    if (!formData.yearsOfExperience) newErrors.yearsOfExperience = 'Years of experience is required';
    if (!formData.houseNo.trim()) newErrors.houseNo = 'House number is required';
    if (!formData.street.trim()) newErrors.street = 'Street is required';
    if (!formData.barangay) newErrors.barangay = 'Please select your barangay';
    if (!isPostalCode(formData.postalCode)) newErrors.postalCode = 'Please enter a 4-digit postal code';
    
    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const validateStep3 = () => {
    const selectedCount = Object.keys(formData.selectedServices).length;
    if (selectedCount === 0) {
      setErrors({ services: 'Please select at least one service' });
      return false;
    }
    
    // Check if all selected services have prices, inside the allowed range
    const allServices = serviceCategories.flatMap((c) => c.services);
    for (const [serviceId, data] of Object.entries(formData.selectedServices)) {
      if (!data.price || data.price <= 0) {
        setErrors({ services: 'Please set a price for all selected services' });
        return false;
      }
      const service = allServices.find((s) => s.id === serviceId);
      if (!service) continue;
      const [min, max] = priceRange(service);
      if (Number(data.price) < min || Number(data.price) > max) {
        setErrors({
          services: `The ${isQuote(service) ? 'inspection fee' : 'price'} for ${service.name} must be between ${peso(min)} and ${peso(max)}.`,
        });
        return false;
      }
    }
    
    return true;
  };

  const validateStep4 = () => {
    const newErrors = {};
    
    if (!formData.idType) newErrors.idType = 'Please select an ID type';
    if (!formData.idFrontImage) newErrors.idFrontImage = 'Please upload front of ID';
    if (!formData.idBackImage) newErrors.idBackImage = 'Please upload back of ID';
    
    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const validateStep5 = () => {
    if (!formData.selfieImage) {
      setErrors({ selfie: 'Please take a selfie holding your ID' });
      return false;
    }
    setErrors({});
    return true;
  };

  const setSelfie = (file, preview) => {
    setFormData(prev => ({ ...prev, selfieImage: file, selfiePreview: preview }));
    if (file) setErrors(prev => ({ ...prev, selfie: '' }));
  };

  const validateStep6 = () => {
    const newErrors = {};
    
    if (!formData.shortIntroduction.trim()) {
      newErrors.shortIntroduction = 'Please provide a short introduction';
    }
    
    if (!formData.termsAccepted) {
      newErrors.termsAccepted = 'Please confirm that these details are true and yours';
    }
    if (!formData.idCheckConsent) {
      newErrors.idCheckConsent = 'Please agree to the ID check. An admin still makes the decision.';
    }
    
    setErrors(newErrors);
    return Object.keys(newErrors).length === 0;
  };

  const getPasswordStrength = () => {
    const password = formData.password;
    if (!password) return { strength: 0, label: '', color: '' };
    
    let strength = 0;
    if (password.length >= 8) strength++;
    if (password.length >= 12) strength++;
    if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;
    if (/\d/.test(password)) strength++;
    if (/[^a-zA-Z0-9]/.test(password)) strength++;
    
    if (strength <= 2) return { strength: 33, label: 'Weak', color: '#dc2626' };
    if (strength <= 3) return { strength: 66, label: 'Good', color: '#fbbf24' };
    return { strength: 100, label: 'Strong', color: '#2563eb' };
  };

  const handleNext = () => {
    let isValid;
    
    switch (currentStep) {
      case 1:
        isValid = validateStep1();
        break;
      case 2:
        isValid = validateStep2();
        break;
      case 3:
        isValid = validateStep3();
        break;
      case 4:
        isValid = validateStep4();
        break;
      case 5:
        isValid = validateStep5();
        break;
      case 6:
        isValid = validateStep6();
        break;
      default:
        isValid = true;
    }
    
    if (isValid) {
      setCurrentStep(prev => prev + 1);
      window.scrollTo(0, 0);
    } else {
      focusFirstError();
    }
  };

  const handleBack = () => {
    setCurrentStep(prev => prev - 1);
    window.scrollTo(0, 0);
  };

  const buildRequestBody = () => {
    const body = new FormData();
    const fields = {
      first_name: formData.firstName.trim(),
      last_name: formData.lastName.trim(),
      email: formData.email.trim(),
      phone: formData.mobileNumber,
      password: formData.password,
      password_confirmation: formData.confirmPassword,
      business_name: formData.businessName.trim(),
      business_description: formData.businessDescription.trim(),
      business_phone: formData.businessContactNumber,
      experience_years: formData.yearsOfExperience,
      house_no: formData.houseNo.trim(),
      street: formData.street.trim(),
      barangay: formData.barangay,
      postal_code: formData.postalCode,
      id_type: formData.idType,
      introduction: formData.shortIntroduction.trim(),
      terms_accepted: formData.termsAccepted ? '1' : '0',
      id_check_consent: formData.idCheckConsent ? '1' : '0',
    };
    if (upgrade) {
      // The account already exists: only the business is sent.
      ['first_name', 'last_name', 'email', 'phone', 'password', 'password_confirmation'].forEach((key) => delete fields[key]);
    }
    Object.entries(fields).forEach(([key, value]) => body.append(key, value));

    Object.entries(formData.selectedServices).forEach(([serviceId, { price }], index) => {
      body.append(`services[${index}][service_id]`, serviceId);
      body.append(`services[${index}][price]`, price);
    });

    body.append('id_front', formData.idFrontImage);
    body.append('id_back', formData.idBackImage);
    if (formData.businessLogo) body.append('logo', formData.businessLogo);
    body.append('selfie', formData.selfieImage);
    if (formData.profilePhoto && !upgrade) body.append('profile_photo', formData.profilePhoto);
    return body;
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    // Only the last step submits (e.g. Enter on an earlier step does not).
    if (currentStep !== 6) return;
    if (!validateStep6()) {
      focusFirstError();
      return;
    }

    setLoading(true);
    setErrors({});

    try {
      if (upgrade) {
        const { data } = await api.post('/account/provider-side', buildRequestBody());
        updateUser(data.user);
      } else {
        await api.post('/register/provider', buildRequestBody());
      }
      setShowSuccess(true);
      window.scrollTo(0, 0);
    } catch (err) {
      const serverErrors = err.response?.status === 422 ? err.response.data.errors || {} : {};
      const fieldErrors = {};
      let firstStep = null;
      Object.entries(serverErrors).forEach(([field, messages]) => {
        const [formField, step] = SERVER_FIELDS[field.split('.')[0]] || [];
        if (!formField) return;
        fieldErrors[formField] = fieldErrors[formField] || messages[0];
        firstStep = firstStep === null ? step : Math.min(firstStep, step);
      });

      if (firstStep !== null) {
        // Go back to the first step with a problem so its error is visible.
        setErrors(fieldErrors);
        setCurrentStep(firstStep);
        focusFirstError();
      } else {
        setErrors({ submit: getErrorMessage(err, upgrade ? 'Could not send your application. Please try again.' : 'Registration failed. Please try again.') });
      }
    } finally {
      setLoading(false);
    }
  };

  if (showSuccess && upgrade) {
    return (
      <RegisterResult
        layout={Frame}
        icon="bi-check-lg"
        title="Application submitted"
        lead="An admin will check your business details and compare your selfie with your ID. Meanwhile you can keep booking services as usual."
      >
        <span className="rg-done-badge"><i className="bi bi-clock-history"></i> Waiting for admin review</span>
        <ol className="rg-timeline">
          <li className="is-done">
            <span className="rg-timeline-icon"><i className="bi bi-check-lg"></i></span>
            <div>
              <strong>Business, ID and selfie sent</strong>
              <p>Your ID and selfie are kept private: only LingkodHub admins can see them.</p>
            </div>
          </li>
          <li>
            <span className="rg-timeline-icon"><i className="bi bi-person-check"></i></span>
            <div>
              <strong>Admin review</strong>
              <p>You will get a notification. If something needs fixing, the reason shows on your business profile.</p>
            </div>
          </li>
          <li>
            <span className="rg-timeline-icon"><i className="bi bi-arrow-left-right"></i></span>
            <div>
              <strong>Switch any time</strong>
              <p>Use "Switch to my business" in your account menu to move between booking and your business.</p>
            </div>
          </li>
        </ol>
        <div className="rg-done-actions">
          <button type="button" className="pl-btn pl-btn-primary pl-btn-lg" onClick={() => navigate('/provider/profile')}>
            Go to my business <i className="bi bi-arrow-right"></i>
          </button>
          <button type="button" className="pl-btn pl-btn-ghost pl-btn-lg" onClick={() => navigate('/resident/dashboard')}>
            Keep booking services
          </button>
        </div>
      </RegisterResult>
    );
  }

  if (showSuccess) {
    const serviceCount = Object.keys(formData.selectedServices).length;
    return (
      <RegisterResult
        icon="bi-check-lg"
        title="Application submitted"
        lead="Thank you for applying. A LingkodHub admin will check your details and compare your selfie with your ID. You can log in now to follow your application."
      >
        <span className="rg-done-badge"><i className="bi bi-clock-history"></i> Waiting for admin review</span>

        <ol className="rg-timeline">
          <li className="is-done">
            <span className="rg-timeline-icon"><i className="bi bi-check-lg"></i></span>
            <div>
              <strong>Account created</strong>
              <p>You can log in with {formData.email}</p>
            </div>
          </li>
          <li className="is-done">
            <span className="rg-timeline-icon"><i className="bi bi-check-lg"></i></span>
            <div>
              <strong>Business details sent</strong>
              <p>{serviceCount} {serviceCount === 1 ? 'service' : 'services'} with your prices</p>
            </div>
          </li>
          <li className="is-done">
            <span className="rg-timeline-icon"><i className="bi bi-check-lg"></i></span>
            <div>
              <strong>ID and selfie uploaded</strong>
              <p>Kept private: only LingkodHub admins can see them</p>
            </div>
          </li>
          <li>
            <span className="rg-timeline-icon"><i className="bi bi-envelope"></i></span>
            <div>
              <strong>Confirm your email</strong>
              <p>We sent a link to {formData.email}. Open it: an admin can approve you only after that. Check the spam folder if you don&apos;t see it.</p>
            </div>
          </li>
          <li>
            <span className="rg-timeline-icon"><i className="bi bi-person-check"></i></span>
            <div>
              <strong>Admin review</strong>
              <p>If something needs fixing, you will see the reason when you log in.</p>
            </div>
          </li>
          <li>
            <span className="rg-timeline-icon"><i className="bi bi-shop"></i></span>
            <div>
              <strong>Listed for residents</strong>
              <p>Once approved, residents in your barangays can find and book you.</p>
            </div>
          </li>
        </ol>

        <div className="rg-done-actions">
          <button type="button" className="pl-btn pl-btn-primary pl-btn-lg" onClick={() => navigate('/login', { state: { email: formData.email } })}>
            Log in <i className="bi bi-arrow-right"></i>
          </button>
          <button type="button" className="pl-btn pl-btn-ghost pl-btn-lg" onClick={() => navigate('/')}>
            Back to home
          </button>
        </div>
      </RegisterResult>
    );
  }

  // Admins can close provider sign-ups (the server refuses them too).
  if (platform && !platform.providerSignupsOpen) {
    return (
      <RegisterResult
        layout={Frame}
        icon="bi-door-closed"
        tone="muted"
        title="Provider sign-ups are closed for now"
        lead={upgrade
          ? 'We are not taking new service providers at the moment. Please check back later.'
          : 'We are not taking new service providers at the moment. Please check back later. Already registered? You can still log in.'}
      >
        <div className="rg-done-actions">
          {upgrade ? (
            <button type="button" className="pl-btn pl-btn-primary pl-btn-lg" onClick={() => navigate('/resident/dashboard')}>Back to home</button>
          ) : (
            <button type="button" className="pl-btn pl-btn-primary pl-btn-lg" onClick={() => navigate('/login')}>Log in</button>
          )}
          <button type="button" className="pl-btn pl-btn-ghost pl-btn-lg" onClick={() => navigate('/')}>Back to home</button>
        </div>
      </RegisterResult>
    );
  }

  return (
    <RegisterShell
      layout={Frame}
      kicker={upgrade ? 'Add a business' : 'Provider application'}
      title="Get booked by residents near you."
      intro={upgrade
        ? 'Your account stays the same; this adds a business side to it. Have a valid government ID and your phone camera ready.'
        : 'About ten minutes. Have a valid government ID and your phone camera ready.'}
      steps={upgrade ? PROVIDER_STEPS.slice(1) : PROVIDER_STEPS}
      current={currentStep - firstStep + 1}
      note={(
        <>
          <strong><i className="bi bi-lock"></i> Your ID stays private</strong>
          Only LingkodHub admins see your ID and selfie. An admin reviews every application before residents can book you.
        </>
      )}
    >
          <form onSubmit={handleSubmit} noValidate>
            {/* Step 1: Account Information */}
            {currentStep === 1 && (
              <div className="registration-step">
                <h1 className="step-title">Create your account</h1>
                <p className="step-description">You'll log in with this email and password to manage your jobs.</p>

                <div className="row">
                  <div className="col-md-6 mb-3">
                    <label className="form-label-enhanced">
                      First name <span className="text-danger">*</span>
                    </label>
                    <input
                      type="text"
                      className={`form-input-enhanced ${errors.firstName ? 'is-invalid' : ''}`}
                      name="firstName"
                      autoComplete="given-name"
                      value={formData.firstName}
                      onChange={handleChange}
                      placeholder="Juan"
                    />
                    {errors.firstName && (
                      <div className="invalid-feedback">{errors.firstName}</div>
                    )}
                  </div>
                  <div className="col-md-6 mb-3">
                    <label className="form-label-enhanced">
                      Last name <span className="text-danger">*</span>
                    </label>
                    <input
                      type="text"
                      className={`form-input-enhanced ${errors.lastName ? 'is-invalid' : ''}`}
                      name="lastName"
                      autoComplete="family-name"
                      value={formData.lastName}
                      onChange={handleChange}
                      placeholder="Dela Cruz"
                    />
                    {errors.lastName && (
                      <div className="invalid-feedback">{errors.lastName}</div>
                    )}
                  </div>
                </div>

                <div className="mb-3">
                  <label className="form-label-enhanced">
                    Email address <span className="text-danger">*</span>
                  </label>
                  <input
                    type="email"
                    className={`form-input-enhanced ${errors.email ? 'is-invalid' : ''}`}
                    name="email"
                    autoComplete="email"
                    value={formData.email}
                    onChange={handleChange}
                    placeholder="you@example.com"
                  />
                  {errors.email && (
                    <div className="invalid-feedback">{errors.email}</div>
                  )}
                </div>

                <div className="mb-3">
                  <label className="form-label-enhanced">
                    Mobile number <span className="text-danger">*</span>
                  </label>
                  <input
                    type="tel"
                    className={`form-input-enhanced ${errors.mobileNumber ? 'is-invalid' : ''}`}
                    name="mobileNumber"
                    autoComplete="tel"
                    value={formData.mobileNumber}
                    onChange={handleChange}
                    placeholder="09XX XXX XXXX"
                  />
                  {errors.mobileNumber && (
                    <div className="invalid-feedback">{errors.mobileNumber}</div>
                  )}
                </div>

                <div className="mb-3">
                  <label className="form-label-enhanced">
                    Password <span className="text-danger">*</span>
                  </label>
                  <div className="password-input-wrapper">
                    <input
                      type={showPassword ? 'text' : 'password'}
                      className={`form-input-enhanced ${errors.password ? 'is-invalid' : ''}`}
                      name="password"
                      autoComplete="new-password"
                      value={formData.password}
                      onChange={handleChange}
                      placeholder="At least 8 characters"
                    />
                    <button
                      type="button"
                      className="password-toggle"
                      onClick={() => setShowPassword(!showPassword)}
                      aria-label={showPassword ? 'Hide password' : 'Show password'}
                      aria-pressed={showPassword}
                    >
                      <i className={`bi bi-eye${showPassword ? '-slash' : ''}`}></i>
                    </button>
                  </div>
                  {errors.password && (
                    <div className="invalid-feedback">{errors.password}</div>
                  )}
                  {formData.password && (
                    <div className="password-strength">
                      <div className="strength-bar">
                        <div 
                          className="strength-fill" 
                          style={{ 
                            width: `${getPasswordStrength().strength}%`,
                            backgroundColor: getPasswordStrength().color 
                          }}
                        ></div>
                      </div>
                      <span 
                        className="strength-label" 
                        style={{ color: getPasswordStrength().color }}
                      >
                        {getPasswordStrength().label}
                      </span>
                    </div>
                  )}
                </div>

                <div className="mb-4">
                  <label className="form-label-enhanced">
                    Confirm password <span className="text-danger">*</span>
                  </label>
                  <div className="password-input-wrapper">
                    <input
                      type={showConfirmPassword ? 'text' : 'password'}
                      className={`form-input-enhanced ${errors.confirmPassword ? 'is-invalid' : ''}`}
                      name="confirmPassword"
                      autoComplete="new-password"
                      value={formData.confirmPassword}
                      onChange={handleChange}
                      placeholder="Type it again"
                    />
                    <button
                      type="button"
                      className="password-toggle"
                      onClick={() => setShowConfirmPassword(!showConfirmPassword)}
                      aria-label={showConfirmPassword ? 'Hide password' : 'Show password'}
                      aria-pressed={showConfirmPassword}
                    >
                      <i className={`bi bi-eye${showConfirmPassword ? '-slash' : ''}`}></i>
                    </button>
                  </div>
                  {errors.confirmPassword && (
                    <div className="invalid-feedback">{errors.confirmPassword}</div>
                  )}
                </div>
              </div>
            )}

            {/* Step 2: Business Information */}
            {currentStep === 2 && (
              <div className="registration-step">
                <h1 className="step-title">About your business</h1>
                <p className="step-description">Residents see your business name, description and experience on your profile.</p>

                <div className="mb-3">
                  <label className="form-label-enhanced">
                    Business name <span className="text-danger">*</span>
                  </label>
                  <input
                    type="text"
                    className={`form-input-enhanced ${errors.businessName ? 'is-invalid' : ''}`}
                    name="businessName"
                    value={formData.businessName}
                    onChange={handleChange}
                    placeholder="e.g., Juan's Plumbing Services"
                  />
                  {errors.businessName && (
                    <div className="invalid-feedback">{errors.businessName}</div>
                  )}
                </div>

                <div className="mb-3">
                  <label className="form-label-enhanced">
                    Business description <span className="text-danger">*</span>
                  </label>
                  <textarea
                    className={`form-input-enhanced ${errors.businessDescription ? 'is-invalid' : ''}`}
                    name="businessDescription"
                    value={formData.businessDescription}
                    onChange={handleChange}
                    placeholder="Describe your business and services..."
                    rows="4"
                  ></textarea>
                  {errors.businessDescription && (
                    <div className="invalid-feedback">{errors.businessDescription}</div>
                  )}
                </div>

                <div className="row">
                  <div className="col-md-6 mb-3">
                    <label className="form-label-enhanced">
                      Business contact number <span className="text-danger">*</span>
                    </label>
                    <input
                      type="tel"
                      className={`form-input-enhanced ${errors.businessContactNumber ? 'is-invalid' : ''}`}
                      name="businessContactNumber"
                      value={formData.businessContactNumber}
                      onChange={handleChange}
                      placeholder="09XX XXX XXXX"
                    />
                    {errors.businessContactNumber && (
                      <div className="invalid-feedback">{errors.businessContactNumber}</div>
                    )}
                  </div>
                  <div className="col-md-6 mb-3">
                    <label className="form-label-enhanced">
                      Years of experience <span className="text-danger">*</span>
                    </label>
                    <input
                      type="number"
                      className={`form-input-enhanced ${errors.yearsOfExperience ? 'is-invalid' : ''}`}
                      name="yearsOfExperience"
                      value={formData.yearsOfExperience}
                      onChange={handleChange}
                      placeholder="e.g., 5"
                      min="0"
                    />
                    {errors.yearsOfExperience && (
                      <div className="invalid-feedback">{errors.yearsOfExperience}</div>
                    )}
                  </div>
                </div>

                <h2 className="section-subtitle">Business address</h2>

                <div className="row">
                  <div className="col-md-6 mb-3">
                    <label className="form-label-enhanced">
                      House no. <span className="text-danger">*</span>
                    </label>
                    <input
                      type="text"
                      className={`form-input-enhanced ${errors.houseNo ? 'is-invalid' : ''}`}
                      name="houseNo"
                      value={formData.houseNo}
                      onChange={handleChange}
                      placeholder="e.g., 123"
                    />
                    {errors.houseNo && (
                      <div className="invalid-feedback">{errors.houseNo}</div>
                    )}
                  </div>
                  <div className="col-md-6 mb-3">
                    <label className="form-label-enhanced">
                      Street <span className="text-danger">*</span>
                    </label>
                    <input
                      type="text"
                      className={`form-input-enhanced ${errors.street ? 'is-invalid' : ''}`}
                      name="street"
                      value={formData.street}
                      onChange={handleChange}
                      placeholder="e.g., JP Laurel Avenue"
                    />
                    {errors.street && (
                      <div className="invalid-feedback">{errors.street}</div>
                    )}
                  </div>
                </div>

                <div className="mb-3">
                  <label className="form-label-enhanced">
                    Barangay <span className="text-danger">*</span>
                  </label>
                  <select
                    className={`form-input-enhanced barangay-select ${errors.barangay ? 'is-invalid' : ''}`}
                    name="barangay"
                    value={formData.barangay}
                    onChange={handleChange}
                  >
                    <option value="">{barangays.length ? 'Select your barangay' : 'Loading barangays...'}</option>
                    {barangays.map((barangay) => (
                      <option key={barangay.id} value={barangay.name}>
                        {barangay.name}
                      </option>
                    ))}
                  </select>
                  {errors.barangay && (
                    <div className="invalid-feedback">{errors.barangay}</div>
                  )}
                  <div className="form-hint">
                    <i className="bi bi-info-circle"></i> All 182 barangays of Davao City available
                  </div>
                </div>

                {formData.barangay && (
                  <div className="mb-3">
                    <label className="form-label-enhanced">District</label>
                    <div className="form-input-readonly">
                      <i className="bi bi-building"></i>
                      {formData.district}
                    </div>
                  </div>
                )}

                <div className="row">
                  <div className="col-md-6 mb-3">
                    <label className="form-label-enhanced">City</label>
                    <div className="form-input-readonly">
                      <i className="bi bi-geo-alt-fill"></i>
                      {DAVAO_CITY}
                    </div>
                  </div>
                  <div className="col-md-6 mb-3">
                    <label className="form-label-enhanced">Province</label>
                    <div className="form-input-readonly">
                      <i className="bi bi-map"></i>
                      {DAVAO_PROVINCE}
                    </div>
                  </div>
                </div>

                <div className="mb-3">
                  <label className="form-label-enhanced" htmlFor="postalCode">
                    Postal code <span className="text-danger">*</span>
                  </label>
                  <input
                    id="postalCode"
                    type="text"
                    inputMode="numeric"
                    maxLength={4}
                    className={`form-input-enhanced ${errors.postalCode ? 'is-invalid' : ''}`}
                    name="postalCode"
                    value={formData.postalCode}
                    onChange={handleChange}
                  />
                  {errors.postalCode && (
                    <div className="invalid-feedback">{errors.postalCode}</div>
                  )}
                  <div className="form-hint">
                    <i className="bi bi-info-circle"></i> Most of Davao City uses 8000; change it if your area has its own code.
                  </div>
                </div>
              </div>
            )}

            {/* Step 3: Services Offered */}
            {currentStep === 3 && (
              <div className="registration-step">
                <h1 className="step-title">Services and prices</h1>
                <p className="step-description">Pick the services you offer and set your price for each. Prices are for your work only.</p>

                {errors.services && (
                  <div className="alert alert-danger mb-3">
                    <i className="bi bi-exclamation-triangle me-2"></i>
                    {errors.services}
                  </div>
                )}

                {servicesLoading && (
                  <div className="text-center text-muted py-3">
                    <span className="spinner-border spinner-border-sm me-2"></span>
                    Loading services...
                  </div>
                )}
                {servicesError && (
                  <div className="alert alert-warning mb-3">
                    <i className="bi bi-exclamation-triangle me-2"></i>
                    {servicesError}
                  </div>
                )}

                <div className="services-grid">
                  {serviceCategories.map((category) => (
                    <div key={category.id} className="service-category-card">
                      <div 
                        className="category-header"
                        onClick={() => toggleCategory(category.id)}
                      >
                        <div className="category-info">
                          <i className={`bi ${category.icon} category-icon`} style={{ color: category.color }}></i>
                          <h4 className="category-name">{category.name}</h4>
                        </div>
                        <div className="category-toggle">
                          {Object.keys(formData.selectedServices).filter(id => 
                            category.services.some(s => s.id === id)
                          ).length > 0 && (
                            <span className="selected-count">
                              {Object.keys(formData.selectedServices).filter(id => 
                                category.services.some(s => s.id === id)
                              ).length} selected
                            </span>
                          )}
                          <i className={`bi bi-chevron-${formData.expandedCategories[category.id] ? 'up' : 'down'}`}></i>
                        </div>
                      </div>

                      {formData.expandedCategories[category.id] && (
                        <div className="category-services">
                          {category.services.map((service) => {
                            const isSelected = formData.selectedServices[service.id]?.selected;
                            return (
                              <div key={service.id} className="service-item">
                                <div className="service-checkbox-wrapper">
                                  <input
                                    type="checkbox"
                                    id={service.id}
                                    checked={isSelected || false}
                                    onChange={() => toggleService(service.id)}
                                    className="service-checkbox"
                                  />
                                  <label htmlFor={service.id} className="service-label">
                                    {service.name}
                                  </label>
                                </div>

                                {isSelected && (
                                  <div className="service-price-input">
                                    <label className="price-label">
                                      {isQuote(service) ? 'Your inspection fee' : `Your price${service.priceUnit ? ` per ${service.priceUnit}` : ' for the job'}`}
                                    </label>
                                    <div className="price-input-wrapper">
                                      <span className="currency">₱</span>
                                      <input
                                        type="number"
                                        className="price-input"
                                        value={formData.selectedServices[service.id]?.price || ''}
                                        onChange={(e) => updateServicePrice(service.id, e.target.value)}
                                        placeholder="0"
                                        min="0"
                                      />
                                    </div>
                                    {isQuote(service) ? (
                                      <small className="price-hint">
                                        Allowed {peso(service.inspectionMinPrice)}–{peso(service.inspectionMaxPrice)}. The cause is only
                                        known on site, so residents book an inspection and you quote the repair after checking
                                        (usually {peso(service.minimumPrice)}–{peso(service.maximumPrice)}). The fee counts toward it.
                                      </small>
                                    ) : (
                                      <small className="price-hint">
                                        Allowed {peso(service.minimumPrice)}–{peso(service.maximumPrice)}{priceSuffix(service)}.
                                        For your work only: parts and materials are agreed with the resident during the job.
                                      </small>
                                    )}
                                  </div>
                                )}
                              </div>
                            );
                          })}
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              </div>
            )}

            {/* Step 4: Government ID */}
            {currentStep === 4 && (
              <div className="registration-step">
                <h1 className="step-title">Government ID</h1>
                <p className="step-description">Upload clear photos of both sides of a valid government-issued ID</p>

                <div className="verification-notice">
                  <i className="bi bi-shield-check"></i>
                  <div>
                    <h4>Why we need this</h4>
                    <p>
                      A LingkodHub admin looks at your ID before approving you, so residents know who is
                      coming to their home. Your ID is kept private: only admins can see it.
                    </p>
                  </div>
                </div>

                <div className="mb-4">
                  <label className="form-label-enhanced">
                    ID type <span className="text-danger">*</span>
                  </label>
                  <select
                    className={`form-input-enhanced ${errors.idType ? 'is-invalid' : ''}`}
                    name="idType"
                    value={formData.idType}
                    onChange={handleChange}
                  >
                    <option value="">Select ID type</option>
                    {idTypes.map((type) => (
                      <option key={type.value} value={type.value}>
                        {type.label}
                      </option>
                    ))}
                  </select>
                  {errors.idType && (
                    <div className="invalid-feedback">{errors.idType}</div>
                  )}
                </div>

                <div className="row">
                  <div className="col-md-6 mb-3">
                    <label className="form-label-enhanced">
                      Front of ID <span className="text-danger">*</span>
                    </label>
                    {!formData.idFrontPreview ? (
                      <label className="id-upload-area">
                        <input
                          type="file"
                          accept="image/*"
                          onChange={(e) => handleImageUpload(e, 'idFrontImage', 'idFrontPreview')}
                          style={{ display: 'none' }}
                        />
                        <i className="bi bi-cloud-upload"></i>
                        <p>Click to upload front of ID</p>
                        <small>PNG, JPG up to 5MB</small>
                      </label>
                    ) : (
                      <div className="id-preview-container">
                        <img src={formData.idFrontPreview} alt="ID Front" className="id-preview" />
                        <button
                          type="button"
                          className="btn-remove-image"
                          onClick={() => removeImage('idFrontImage', 'idFrontPreview')}
                        >
                          <i className="bi bi-trash"></i>
                        </button>
                      </div>
                    )}
                    {errors.idFrontImage && (
                      <div className="invalid-feedback d-block">{errors.idFrontImage}</div>
                    )}
                  </div>

                  <div className="col-md-6 mb-3">
                    <label className="form-label-enhanced">
                      Back of ID <span className="text-danger">*</span>
                    </label>
                    {!formData.idBackPreview ? (
                      <label className="id-upload-area">
                        <input
                          type="file"
                          accept="image/*"
                          onChange={(e) => handleImageUpload(e, 'idBackImage', 'idBackPreview')}
                          style={{ display: 'none' }}
                        />
                        <i className="bi bi-cloud-upload"></i>
                        <p>Click to upload back of ID</p>
                        <small>PNG, JPG up to 5MB</small>
                      </label>
                    ) : (
                      <div className="id-preview-container">
                        <img src={formData.idBackPreview} alt="ID Back" className="id-preview" />
                        <button
                          type="button"
                          className="btn-remove-image"
                          onClick={() => removeImage('idBackImage', 'idBackPreview')}
                        >
                          <i className="bi bi-trash"></i>
                        </button>
                      </div>
                    )}
                    {errors.idBackImage && (
                      <div className="invalid-feedback d-block">{errors.idBackImage}</div>
                    )}
                  </div>
                </div>
              </div>
            )}

            {/* Step 5: Selfie holding the ID */}
            {currentStep === 5 && (
              <div className="registration-step">
                <h1 className="step-title">Selfie with your ID</h1>
                <p className="step-description">Take a photo of yourself holding the ID you just uploaded</p>

                <div className="verification-notice">
                  <i className="bi bi-person-check"></i>
                  <div>
                    <h4>How this is used</h4>
                    <p>
                      An admin compares this photo with your ID to make sure the account is really yours.
                      Nothing is checked automatically, and the photo is kept private.
                    </p>
                  </div>
                </div>

                <SelfieCapture
                  value={formData.selfieImage}
                  preview={formData.selfiePreview}
                  onChange={setSelfie}
                  error={errors.selfie}
                />
              </div>
            )}

            {/* Step 6: Review & Submit */}
            {currentStep === 6 && (
              <div className="registration-step">
                <h1 className="step-title">Review and submit</h1>
                <p className="step-description">Check your details. You can go back to change anything before you submit.</p>

                <div className="review-section">
                  <h4 className="review-section-title">
                    <i className="bi bi-person-circle"></i> Account
                  </h4>
                  <div className="review-grid">
                    <div className="review-item">
                      <span className="review-label">Name</span>
                      <span className="review-value">{upgrade ? user?.name : `${formData.firstName} ${formData.lastName}`}</span>
                    </div>
                    <div className="review-item">
                      <span className="review-label">Email</span>
                      <span className="review-value">{upgrade ? user?.email : formData.email}</span>
                    </div>
                    <div className="review-item">
                      <span className="review-label">Mobile</span>
                      <span className="review-value">{upgrade ? user?.phone : formData.mobileNumber}</span>
                    </div>
                  </div>
                </div>

                <div className="review-section">
                  <h4 className="review-section-title">
                    <i className="bi bi-briefcase"></i> Business
                  </h4>
                  <div className="review-grid">
                    <div className="review-item">
                      <span className="review-label">Business Name</span>
                      <span className="review-value">{formData.businessName}</span>
                    </div>
                    <div className="review-item">
                      <span className="review-label">Contact Number</span>
                      <span className="review-value">{formData.businessContactNumber}</span>
                    </div>
                    <div className="review-item">
                      <span className="review-label">Experience</span>
                      <span className="review-value">{formData.yearsOfExperience} years</span>
                    </div>
                    <div className="review-item full-width">
                      <span className="review-label">Description</span>
                      <span className="review-value">{formData.businessDescription}</span>
                    </div>
                    <div className="review-item full-width">
                      <span className="review-label">Address</span>
                      <span className="review-value">
                        {formData.houseNo} {formData.street}, {formData.barangay}<br />
                        {formData.district}<br />
                        {formData.city}, {formData.province} {formData.postalCode}
                      </span>
                    </div>
                  </div>
                </div>

                <div className="review-section">
                  <h4 className="review-section-title">
                    <i className="bi bi-tools"></i> Services and prices ({Object.keys(formData.selectedServices).length})
                  </h4>
                  <div className="services-review">
                    {Object.entries(formData.selectedServices).map(([serviceId, data]) => {
                      const service = serviceCategories
                        .flatMap(c => c.services)
                        .find(s => s.id === serviceId);
                      return (
                        <div key={serviceId} className="service-review-item">
                          <span className="service-name">{service?.name}</span>
                          <span className="service-price">{peso(data.price)}{priceSuffix(service)}</span>
                        </div>
                      );
                    })}
                  </div>
                </div>

                <div className="review-section">
                  <h4 className="review-section-title">
                    <i className="bi bi-shield-check"></i> Documents for admin review
                  </h4>
                  <div className="verification-status-grid">
                    <div className="status-item">
                      <i className="bi bi-paperclip"></i>
                      <span>{idTypes.find((type) => type.value === formData.idType)?.label || 'Government ID'}, front and back</span>
                    </div>
                    <div className="status-item">
                      <i className="bi bi-paperclip"></i>
                      <span>Selfie holding your ID</span>
                    </div>
                  </div>
                  <p className="form-hint mt-2 mb-0">
                    Not checked yet: an admin reviews these after you submit. Until you are approved,
                    residents cannot find or book you.
                  </p>
                </div>

                <div className="mb-3">
                  <label className="form-label-enhanced">
                    Short introduction <span className="text-danger">*</span>
                  </label>
                  <textarea
                    className={`form-input-enhanced ${errors.shortIntroduction ? 'is-invalid' : ''}`}
                    name="shortIntroduction"
                    value={formData.shortIntroduction}
                    onChange={handleChange}
                    placeholder="Write a brief introduction about yourself and your services..."
                    rows="4"
                  ></textarea>
                  {errors.shortIntroduction && (
                    <div className="invalid-feedback">{errors.shortIntroduction}</div>
                  )}
                  <small className="form-hint">
                    This will be displayed on your provider profile
                  </small>
                </div>

                <div className="terms-checkbox">
                  <input
                    type="checkbox"
                    id="termsAccepted"
                    name="termsAccepted"
                    checked={formData.termsAccepted}
                    onChange={handleChange}
                    className="terms-input"
                  />
                  <label htmlFor="termsAccepted" className="terms-label">
                    I confirm that these details are true and that the ID and selfie are mine. I understand that a
                    LingkodHub admin reviews them before residents can book me.
                  </label>
                </div>
                {errors.termsAccepted && (
                  <div className="invalid-feedback d-block">{errors.termsAccepted}</div>
                )}

                <div className="terms-checkbox terms-checkbox-next">
                  <input
                    type="checkbox"
                    id="idCheckConsent"
                    name="idCheckConsent"
                    checked={formData.idCheckConsent}
                    onChange={handleChange}
                    className="terms-input"
                    aria-describedby="idCheckConsentHint"
                  />
                  <label htmlFor="idCheckConsent" className="terms-label">
                    I agree that LingkodHub may check my ID photos for signs of editing, including by sending them to
                    an AI service (Claude, by Anthropic).
                    <small id="idCheckConsentHint" className="terms-hint">
                      This helps catch fake or borrowed IDs. Only the ID photos, the ID type and your name are sent, and
                      an admin always makes the final decision.
                    </small>
                  </label>
                </div>
                {errors.idCheckConsent && (
                  <div className="invalid-feedback d-block">{errors.idCheckConsent}</div>
                )}

                {errors.submit && (
                  <div className="alert alert-danger mt-3">
                    <i className="bi bi-exclamation-triangle me-2"></i>
                    {errors.submit}
                  </div>
                )}
              </div>
            )}

            {/* Navigation Buttons */}
            <div className="registration-actions">
              {currentStep > firstStep && (
                <button
                  type="button"
                  className="btn btn-back"
                  onClick={handleBack}
                >
                  <i className="bi bi-arrow-left"></i> Back
                </button>
              )}
              
              {currentStep < 6 ? (
                // Distinct keys stop React from reusing this button as the submit button,
                // which would make the "Continue" click on step 5 submit the form.
                <button
                  key="next"
                  type="button"
                  className="btn btn-next"
                  onClick={handleNext}
                >
                  Continue <i className="bi bi-arrow-right"></i>
                </button>
              ) : (
                <button
                  key="submit"
                  type="submit"
                  className="btn btn-submit"
                  disabled={loading}
                >
                  {loading ? (
                    <>
                      <span className="spinner-border spinner-border-sm"></span>
                      Submitting...
                    </>
                  ) : (
                    <>
                      Submit application <i className="bi bi-arrow-right"></i>
                    </>
                  )}
                </button>
              )}
            </div>
          </form>

          {/* Footer Links */}
          {!upgrade && (
          <div className="registration-footer">
            <p className="footer-text">
              Already have an account? <Link to="/login" className="footer-link">Log in</Link>
            </p>
            <p className="footer-text">
              Looking for help at home? <Link to="/register/resident" className="footer-link">Create a resident account</Link>
            </p>
          </div>
          )}
    </RegisterShell>
  );
};

export default RegisterProvider;
